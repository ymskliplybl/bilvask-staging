<?php
namespace Bilvask\Subscriptions;

final class Gateway {
    public static function staging(): bool {
        return self::origin()==='https://staging1795180219.bilvask.fo';
    }
    public static function origin(): string {
        $url=home_url(); $host=wp_parse_url($url,PHP_URL_HOST);
        if (wp_parse_url($url,PHP_URL_SCHEME)!=='https' || wp_parse_url($url,PHP_URL_PORT)) return '';
        if (isset($_SERVER['HTTP_HOST']) && strtolower($_SERVER['HTTP_HOST'])!==$host) return '';
        return 'https://'.$host;
    }
    public static function production(): bool {
        return self::origin()==='https://bilvask.fo' && defined('BILVASK_SUB_ENVIRONMENT') && BILVASK_SUB_ENVIRONMENT==='production';
    }
    public static function supported(): bool { return self::staging() || self::production(); }
    public static function liveEnabled(): bool {
        return self::production() && defined('BILVASK_SUB_LIVE_PAYMENTS') && BILVASK_SUB_LIVE_PAYMENTS===true;
    }
    public static function option(string $suffix): string { return 'bilvask_sub_'.(self::production()?'live_':'').$suffix; }
    public static function recipientAllowed(string $email): bool {
        return self::supported() && is_email($email) && (self::production() || strtolower($email)===strtolower(get_option('bilvask_sub_test_email','')));
    }
    public static function terms(): array {
        $t=get_option('bilvask_sub_live_terms',[]);
        if (!is_array($t) || empty($t['approved']) || empty($t['version']) || empty($t['text']) || strlen($t['text'])>40000 || preg_match('/STAGING TEST ONLY|\[(?:LØGFRØÐILIGT|V-TAL|BÚSTAÐUR|TELDUPOSTUR|SLÓÐ)/u',$t['text'])) return [];
        return $t;
    }
    public static function checkoutEnabled(): bool {
        return self::supported() && get_option(self::option('checkout_enabled'),false) && (!self::production() || self::liveEnabled() && self::terms() && self::secret('api_key') && self::secret('private_key') && self::secret('merchant_id'));
    }
    public static function owns(array $s): bool {
        if (!self::supported()) return false;
        $d=$s['data'];
        if (self::staging()) return ($d['environment']??'staging')==='staging';
        return ($d['environment']??'')==='production' && ($d['origin']??'')===self::origin() && (string)($d['merchant_id']??'')===self::secret('merchant_id');
    }
    public static function assertOwns(array $s): void {
        if (!self::owns($s)) throw new \RuntimeException('Subscription environment or merchant mismatch.');
    }
    public static function callbackUrl(): string {
        $url=rest_url('bilvask-sub/v1/callback');
        if (!self::supported() || wp_parse_url($url,PHP_URL_SCHEME)!=='https' || wp_parse_url($url,PHP_URL_HOST)!==wp_parse_url(home_url(),PHP_URL_HOST) || wp_parse_url($url,PHP_URL_PORT)) throw new \RuntimeException('Callback origin mismatch.');
        return $url;
    }
    public static function secret(string $key): string {
        $constant=(self::production()?'BILVASK_LIVE_':'BILVASK_TEST_').strtoupper($key);
        if (defined($constant)) return (string)constant($constant);
        $stored=get_option(self::option('secrets'),[])[$key]??'';
        if (!$stored || !function_exists('sodium_crypto_secretbox_open')) return '';
        $raw=base64_decode($stored,true);
        if (!$raw || strlen($raw)<=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
        $plain=sodium_crypto_secretbox_open(substr($raw,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),substr($raw,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),hash('sha256',wp_salt('auth'),true));
        return $plain===false?'':$plain;
    }
    public static function storeSecret(string $key,string $value): void {
        if (!function_exists('sodium_crypto_secretbox')) throw new \RuntimeException('Sodium is required for protected settings.');
        $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $all=get_option(self::option('secrets'),[]);
        $all[$key]=base64_encode($nonce.sodium_crypto_secretbox($value,$nonce,hash('sha256',wp_salt('auth'),true)));
        update_option(self::option('secrets'),$all,false);
    }
    public function request(string $path,string $method='GET',?array $data=null): array {
        if (!self::supported() || !self::secret('api_key') || !self::secret('merchant_id')) throw new \RuntimeException('Payment gateway is not configured for this environment.');
        if (self::production() && strtoupper($method)!=='GET' && !self::liveEnabled()) throw new \RuntimeException('Live payments are disabled.');
        $args=['method'=>$method,'timeout'=>20,'redirection'=>0,'headers'=>[
            'Authorization'=>'Basic '.base64_encode(':'.self::secret('api_key')),'Accept-Version'=>'v10',
            'Content-Type'=>'application/json','Accept'=>'application/json',
            'QuickPay-Callback-Url'=>self::callbackUrl()]];
        if ($data!==null) $args['body']=wp_json_encode($data);
        $r=wp_remote_request('https://api.quickpay.net'.$path,$args);
        if (is_wp_error($r)) throw new \RuntimeException('Provider response uncertain; reconcile before retrying.');
        $code=wp_remote_retrieve_response_code($r);
        if ($code<200 || $code>=300) throw new \RuntimeException('Provider request unresolved (HTTP '.(int)$code.').');
        return json_decode(wp_remote_retrieve_body($r),true,512,JSON_THROW_ON_ERROR)??[];
    }
    public function validate(array $p,string $reference,string $type='Payment'): void {
        if (($p['order_id']??'')!==$reference || (string)($p['merchant_id']??'')!==self::secret('merchant_id') || ($p['currency']??'')!=='DKK' || ($p['type']??'')!==$type) throw new \RuntimeException('Provider identity mismatch.');
        // Never permit live transactions to confer test entitlement.
        if (!self::supported() || ($p['test_mode']??null)!==self::staging()) throw new \RuntimeException('Quickpay payment mode mismatch. Staff review required.');
    }
    public function signed(string $raw,string $signature): array {
        $key=self::secret('private_key');
        if (!$key || !preg_match('/^[a-f0-9]{64}$/iD',$signature) || !hash_equals(hash_hmac('sha256',$raw,$key),strtolower($signature))) throw new \RuntimeException('Invalid callback signature.');
        return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    }
    public function checkout(array $s,bool $replace=false): string {
        self::assertOwns($s);
        if (!self::checkoutEnabled()) throw new \RuntimeException('Checkout is not enabled.');
        $d=$s['data']; $ref=$replace?$d['replacement_ref']:$s['ref'];
        $id=$replace?($d['replacement_id']??0):($d['gateway_id']??0);
        if (!$id) throw new \RuntimeException('Missing persisted provider authorization.');
        $r=$this->request('/subscriptions/'.$id.'/link','PUT',[
            'amount'=>$d['quote']['amount'],'language'=>'da','auto_fee'=>false,
            'continue_url'=>home_url('/?bilvask-hald=1&payment=return'.($replace?'&card_return='.$id:'')),
            'cancel_url'=>home_url('/?bilvask-hald=1&payment=cancelled'),
            'callback_url'=>self::callbackUrl()]);
        if (!str_starts_with($r['url']??'','https://payment.quickpay.net/subscriptions/')) throw new \RuntimeException('Unexpected checkout destination.');
        return $r['url'];
    }
}
