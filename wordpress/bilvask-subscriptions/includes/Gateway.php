<?php
namespace Bilvask\Subscriptions;

final class Gateway {
    public static function staging(): bool {
        return wp_parse_url(home_url(),PHP_URL_HOST)==='staging1795180219.bilvask.fo';
    }
    public static function secret(string $key): string {
        $constant='BILVASK_TEST_'.strtoupper($key);
        if (defined($constant)) return (string)constant($constant);
        $stored=get_option('bilvask_sub_secrets',[])[$key]??'';
        if (!$stored || !function_exists('sodium_crypto_secretbox_open')) return '';
        $raw=base64_decode($stored,true);
        if (!$raw || strlen($raw)<=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
        $plain=sodium_crypto_secretbox_open(substr($raw,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),substr($raw,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),hash('sha256',wp_salt('auth'),true));
        return $plain===false?'':$plain;
    }
    public static function storeSecret(string $key,string $value): void {
        if (!function_exists('sodium_crypto_secretbox')) throw new \RuntimeException('Sodium is required for protected settings.');
        $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $all=get_option('bilvask_sub_secrets',[]);
        $all[$key]=base64_encode($nonce.sodium_crypto_secretbox($value,$nonce,hash('sha256',wp_salt('auth'),true)));
        update_option('bilvask_sub_secrets',$all,false);
    }
    public function request(string $path,string $method='GET',?array $data=null): array {
        if (!self::staging() || !self::secret('api_key') || !self::secret('merchant_id')) throw new \RuntimeException('Staging test gateway is not configured.');
        $args=['method'=>$method,'timeout'=>20,'redirection'=>0,'headers'=>[
            'Authorization'=>'Basic '.base64_encode(':'.self::secret('api_key')),'Accept-Version'=>'v10',
            'Content-Type'=>'application/json','Accept'=>'application/json',
            'QuickPay-Callback-Url'=>rest_url('bilvask-sub/v1/callback')]];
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
        if (($p['test_mode']??null)!==true) throw new \RuntimeException('Quickpay test mode was not confirmed. Staff review required.');
    }
    public function signed(string $raw,string $signature): array {
        $key=self::secret('private_key');
        if (!$key || !preg_match('/^[a-f0-9]{64}$/iD',$signature) || !hash_equals(hash_hmac('sha256',$raw,$key),strtolower($signature))) throw new \RuntimeException('Invalid callback signature.');
        return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    }
    public function checkout(array $s,bool $replace=false): string {
        $d=$s['data']; $ref=$replace?$d['replacement_ref']:$s['ref'];
        $id=$replace?($d['replacement_id']??0):($d['gateway_id']??0);
        if (!$id) throw new \RuntimeException('Missing persisted provider authorization.');
        $r=$this->request('/subscriptions/'.$id.'/link','PUT',[
            'amount'=>$d['quote']['amount'],'language'=>'da','auto_fee'=>false,
            'continue_url'=>home_url('/?bilvask-hald=1&payment=return'.($replace?'&card_return='.$id:'')),
            'cancel_url'=>home_url('/?bilvask-hald=1&payment=cancelled'),
            'callback_url'=>rest_url('bilvask-sub/v1/callback')]);
        if (!str_starts_with($r['url']??'','https://payment.quickpay.net/subscriptions/')) throw new \RuntimeException('Unexpected checkout destination.');
        return $r['url'];
    }
}
