<?php
namespace Bilvask\Subscriptions;

final class Engine {
    public static bool $sendingPrivateMail=false;
    public Store $store;
    public Gateway $gateway;
    private bool $verifyTestAuthorization=false;
    public function __construct() { $this->store=new Store(); $this->gateway=new Gateway(); }
    public function products(): array { return get_option('bilvask_sub_products',[
        'bronsa'=>['name'=>'Bronsa','price'=>29900,'active'=>true,'description'=>'Ein góð og bílig loysn'],
        'silvur'=>['name'=>'Silvur','price'=>39900,'active'=>true,'description'=>'Betri røkt og glansur'],
        'gull'=>['name'=>'Gull','price'=>44900,'active'=>true,'description'=>'Mesta røktin alt árið']]); }
    public function percent(string $product,string $audience,int $at): int {
        return Rules::discount(get_option('bilvask_sub_campaigns',[])[$product]??[],$audience,$at);
    }
    public function rate(string $scope,int $max=6): void {
        $ref=hash_hmac('sha256',$scope,wp_salt('nonce'));
        $this->store->locked('rate:'.$ref,function() use($ref,$max) {
            $r=$this->store->find('rate',$ref);
            if (!$r) { $this->store->create('rate',$ref,'active',['at'=>time(),'count'=>1]); return; }
            if ($r['data']['at']<time()-3600) $r['data']=['at'=>time(),'count'=>0];
            if ($r['data']['count'] >= $max) throw new \RuntimeException('Ov nógvar royndir. Royn aftur seinni.');
            $r['data']['count']++; $this->store->save($r);
        });
    }
    public function token(int $owner,string $purpose,int $seconds=86400): string {
        $raw=bin2hex(random_bytes(32));
        $this->store->create('token',hash('sha256',$raw),'unused',['purpose'=>$purpose,'expires'=>time()+$seconds],$owner);
        return $raw;
    }
    public function consume(string $raw,string $purpose): int {
        return $this->store->locked('token:'.hash('sha256',$raw),function() use($raw,$purpose) {
            $r=$this->store->find('token',hash('sha256',$raw));
            if (!$r || $r['state']!=='unused' || $r['data']['purpose']!==$purpose || $r['data']['expires']<=time()) throw new \RuntimeException('Slóðin er útgingin. Bið um eina nýggja.');
            $owner=$this->store->get($r['owner']); if (!$owner || !Gateway::owns($owner)) throw new \RuntimeException('Link environment mismatch.');
            $r['state']='used'; $this->store->save($r); return $r['owner'];
        });
    }
    public function linkUsable(string $raw,string $purpose): bool {
        if (!in_array($purpose,['verify','access'],true) || !preg_match('/^[a-f0-9]{64}$/D',$raw)) return false;
        $r=$this->store->find('token',hash('sha256',$raw));
        return $r && $r['state']==='unused' && $r['data']['purpose']===$purpose && $r['data']['expires']>time();
    }
    /** Old links identify only where to email a new link; they never grant a session. */
    public function renewLink(string $raw,string $purpose): void {
        if (!Gateway::supported()) throw new \DomainException('Unsupported environment.');
        $this->rate('link_recovery_ip:'.($_SERVER['REMOTE_ADDR']??''),8);
        if (!in_array($purpose,['verify','access'],true) || !preg_match('/^[a-f0-9]{64}$/D',$raw)) return;
        $r=$this->store->find('token',hash('sha256',$raw));
        if (!$r || $r['data']['purpose']!==$purpose) return;
        $this->store->locked('sub:'.$r['owner'],function() use($r) {
            $s=$this->store->get($r['owner']);
            if (!$s || $s['kind']!=='subscription' || !Gateway::recipientAllowed($s['data']['email']) || !Gateway::owns($s)) return;
            $this->rate('link_recovery_sub:'.$s['id'],3);
            $next=$s['state']==='unverified'?'verify':'access';
            $link=home_url('/?bilvask-hald=1&'.$next.'='.$this->token($s['id'],$next));
            $subject=$next==='verify'?'Vátta tín teldupost':'Umsit títt vaskihald';
            $this->email($s['id'],$next.':'.bin2hex(random_bytes(8)),$subject,"Vaskipakki: ".$s['data']['product']['name']."\nNummarpláta: ".$s['data']['plate']."\n\nOpna nýggju slóðina í tí kaga, har tú vilt halda fram:\n$link\n\nSlóðin kann nýtast eina ferð og er galdandi í í mesta lagi 24 tímar. At biðja um eina slóð broytir ikki haldið og tekur einki gjald.");
            $this->store->audit('customer_link_renewed',$s['id'],['purpose'=>$next]);
        });
    }
    public function session(int $owner): void {
        $token=$this->token($owner,'session',3600);
        setcookie('bvsub_session',$token,['expires'=>time()+3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        $_COOKIE['bvsub_session']=$token;
    }
    public function current(): ?array {
        $raw=$_COOKIE['bvsub_session']??'';
        if (!is_string($raw) || !preg_match('/^[a-f0-9]{64}$/D',$raw)) return null;
        $r=$this->store->find('token',hash('sha256',$raw));
        if (!$r || $r['data']['purpose']!=='session' || $r['data']['expires']<=time()) return null;
        $s=$this->store->get($r['owner']); return $s && Gateway::owns($s)?$s:null;
    }
    public function email(int $owner,string $event,string $subject,string $body,bool $admin=false): void {
        $s=$this->store->get($owner); if (!$s || !Gateway::owns($s)) return;
        $to=$admin?get_option(Gateway::option('admin'),Gateway::production()?'info@bilvask.fo':get_option('admin_email')):$s['data']['email'];
        $allowed=$admin?get_option(Gateway::option('admin'),''):($s['data']['email']??'');
        if (!is_email($allowed) || strtolower($to)!==strtolower($allowed) || !$admin && !Gateway::recipientAllowed($to)) {
            // Customer tests and Admin alerts each use their explicitly configured recipient.
            $this->store->audit('mail_blocked_test_recipient',$owner,['event'=>$event]); return;
        }
        $ref=$owner.':'.$event;
        if ($this->store->find('mail',$ref)) return;
        $rendered=MailTemplates::render($event,$subject,$body,$s['data']);
        $subject=$rendered['subject']; $body=$rendered['body'];
        $m=$this->store->create('mail',$ref,'sending',['to'=>$to,'subject'=>$subject,'event'=>$event,'at'=>time(),'body'=>MailTemplates::redact($body)],$owner);
        self::$sendingPrivateMail=true;
        $plainBody=$body;
        $alternate=static function($mailer) use($plainBody): void { $mailer->AltBody=$plainBody; };
        add_action('phpmailer_init',$alternate);
        try { $ok=wp_mail($to,(Gateway::staging()?'[BILVASK TEST] ':'').$subject,MailTemplates::html($event,$subject,$body),['Content-Type: text/html; charset=UTF-8']); }
        finally { remove_action('phpmailer_init',$alternate); self::$sendingPrivateMail=false; }
        $m['state']=$ok?'transport_accepted':'failed'; $this->store->save($m);
    }
    public function accessBody(int $owner): string {
        return "\nUmsit títt hald: ".home_url('/?bilvask-hald=1&access='.$this->token($owner,'access'))."\nTelefon: +298 716060\n".(Gateway::staging()?"TEST — eingin verulig atgongd til vaskihøllina.\n":"");
    }
    public function signup(array $input): array {
        if (!Gateway::supported() || Gateway::production() && !Gateway::checkoutEnabled()) throw new \DomainException('Checkout is not enabled.');
        $this->rate('signup:'.($_SERVER['REMOTE_ADDR']??''));
        $email=sanitize_email($input['email']??'');
        if (!Gateway::recipientAllowed($email)) throw new \DomainException(Gateway::staging()?'Bert góðkendur test-teldupostur kann nýtast í staging.':'Skriva ein gildan teldupost.');
        $plan=sanitize_key($input['plan']??''); $product=$this->products()[$plan]??null;
        if (!$product || empty($product['active'])) throw new \DomainException('Vel ein virknan vaskipakka.');
        $d=['plan'=>$plan,'name'=>sanitize_text_field($input['name']??''),'surname'=>sanitize_text_field($input['surname']??''),
            'phone'=>sanitize_text_field($input['phone']??''),'email'=>$email,'plate'=>strtoupper(preg_replace('/[^a-z0-9]/i','',$input['plate']??'')),
            'pin_hash'=>password_hash($pin=Rules::pin($input['pin']??''),PASSWORD_DEFAULT),'product'=>$product,'base'=>$product['price'],
            'quote'=>Rules::quote($product['price'],time(),$this->percent($plan,'new',time())),
            'terms_version'=>Gateway::production()?Gateway::terms()['version']:'2026-11-30-test-draft','created'=>time(),'paid_through'=>0,'next_due'=>0,'handover'=>'not_due','key_action'=>'none','end'=>0];
        foreach (['name','surname','phone','plate'] as $field) if (strlen($d[$field])<1 || strlen($d[$field])>100) throw new \DomainException('Fyll út allar kravdar upplýsingar.');
        if (empty($input['eligible']) || empty($input['terms'])) throw new \DomainException('Vátta bil og treytir.');
        $d['environment']=Gateway::production()?'production':'staging'; $d['origin']=Gateway::origin(); $d['merchant_id']=Gateway::secret('merchant_id');
        if (Gateway::production()) $d['terms_text']=Gateway::terms()['text'];
        // Keep only the PIN hash; email the submitted identification code for customer reference.
        $s=$this->store->create('subscription','bs'.bin2hex(random_bytes(8)),'unverified',$d);
        $link=home_url('/?bilvask-hald=1&verify='.$this->token($s['id'],'verify'));
        $this->email($s['id'],'verify','Vátta tín teldupost',(Gateway::staging()?"TEST\n":"")."Vátta teldupostin og halt fram við tekningini:\n$link\nSlóðin er galdandi í í mesta lagi 24 tímar."."\n\n".$this->identificationBody($pin));
        $this->store->audit('signup_created',$s['id']); return $s;
    }
    public function identificationBody(string $pin): string {
        return "Tín eyðmerkingarkota: ".Rules::pin($pin)."\nKotan er bert til eyðmerking í vaskihøllini — ikki til innritan á netinum. Tú finnur hana aftur í hesum teldupostinum.";
    }
    public function changePin(int $id,string $pin): void {
        $pin=Rules::pin($pin);
        $this->rate('pin_change:'.$id,6);
        $this->store->locked('sub:'.$id,function() use($id,$pin) {
            $s=$this->store->get($id); if ($s) Gateway::assertOwns($s);
            if (!$s || $s['kind']!=='subscription') throw new \DomainException('Hald ikki funnið.');
            $s['data']['pin_hash']=password_hash($pin,PASSWORD_DEFAULT);
            $this->store->save($s); $this->store->audit('pin_reset',$id);
            $this->email($id,'pin:'.bin2hex(random_bytes(8)),'Tín eyðmerkingarkota er dagførd',$this->identificationBody($pin));
        });
    }
    public function resendVerification(int $id): void {
        if (!Gateway::supported()) throw new \DomainException('Unsupported environment.');
        $this->store->locked('sub:'.$id,function() use($id) {
            $s=$this->store->get($id); if ($s) Gateway::assertOwns($s);
            if (!$s || $s['kind']!=='subscription' || $s['state']!=='unverified') throw new \DomainException('Only unverified subscriptions can receive verification mail.');
            if (!Gateway::recipientAllowed($s['data']['email']) || !Gateway::owns($s)) throw new \DomainException('Recipient is not the approved test mailbox.');
            $this->rate('resend_verify:'.$id,3);
            $link=home_url('/?bilvask-hald=1&verify='.$this->token($id,'verify'));
            $this->email($id,'verify:'.bin2hex(random_bytes(8)),'Vátta tín teldupost',"Vaskipakki: ".$s['data']['product']['name']."\nNummarpláta: ".$s['data']['plate']."\n\nVátta teldupostin og halt fram við tekningini:\n$link\n\nSlóðin er galdandi í í mesta lagi 24 tímar. Einki gjald er tikið enn.");
            $this->store->audit('verification_resent',$id);
        });
    }
    public function authorize(int $id,bool $replace=false): string {
        return $this->store->locked('sub:'.$id,function() use($id,$replace) {
            $s=$this->store->get($id); if ($s) Gateway::assertOwns($s); $d=&$s['data'];
            if (!$replace && in_array($s['state'],['active','cancellation_scheduled'],true) && $d['paid_through']>time()) return home_url('/?bilvask-hald=1&payment=return');
            if (!$replace && !in_array($s['state'],['verified','pending_auth'],true)) throw new \DomainException('Tekningin kann ikki gjaldast í hesi støðu.');
            if (!$replace && $d['quote']['expires']<=time()) throw new \DomainException('Prísdømið er útgingið. Vátta dagførdan prís fyrst.');
            if (!empty($d['end']) && $d['end']<=time()) throw new \DomainException('Haldið er endað.');
            if (!$replace && !empty($d['authorized'])) { $this->initial($s); return home_url('/?bilvask-hald=1'); }
            $field=$replace?'replacement_id':'gateway_id';
            if (empty($d[$field])) {
                if (!empty($d[$replace?'replacement_intent':'auth_intent'])) throw new \RuntimeException('Gjaldsheimild skal kannast av Admin áðrenn nýggja roynd.');
                $ref=$replace?'br'.bin2hex(random_bytes(8)):$s['ref'];
                $d[$replace?'replacement_ref':'auth_ref']=$ref;
                $d[$replace?'replacement_intent':'auth_intent']=time(); $this->store->save($s);
                $p=$this->gateway->request('/subscriptions','POST',['order_id'=>$ref,'currency'=>'DKK','description'=>'Bilvask '.(Gateway::staging()?'TEST ':'').$d['product']['name']]);
                if (($p['order_id']??'')!==$ref || (string)($p['merchant_id']??'')!==Gateway::secret('merchant_id') || empty($p['id'])) throw new \RuntimeException('Provider authorization identity mismatch.');
                $d[$field]=(int)$p['id']; $s['state']=$replace?$s['state']:'pending_auth'; $this->store->save($s);
            }
            return $this->gateway->checkout($s,$replace);
        });
    }
    public function requote(int $id): void {
        $this->store->locked('sub:'.$id,function() use($id) {
            $s=$this->store->get($id); if ($s) Gateway::assertOwns($s);
            if ($s['data']['paid_through'] || $this->store->list('order',$id)) throw new \DomainException('Gjald er longu sent. Admin má kanna støðuna.');
            $p=$this->products()[$s['data']['plan']];
            if (empty($p['active'])) throw new \DomainException('Pakka ikki tøkur.');
            $s['data']['product']=$p; $s['data']['base']=$p['price'];
            $s['data']['quote']=Rules::quote($p['price'],time(),$this->percent($s['data']['plan'],'new',time()));
            $s['data']['quote_accepted']=time(); $this->store->save($s);
        });
    }
    public function callback(array $p): void {
        $ref=$p['order_id']??'';
        if (($p['type']??'')==='Subscription') {
            $s=$this->store->find('subscription',$ref);
            if (!$s) foreach ($this->store->list('subscription') as $candidate) if (($candidate['data']['replacement_ref']??'')===$ref) { $s=$candidate; break; }
            if (!$s) throw new \DomainException('Unknown subscription.');
            Gateway::assertOwns($s);
            $this->store->locked('sub:'.$s['id'],function() use($s,$p,$ref) {
                $s=$this->store->get($s['id']); Gateway::assertOwns($s); $this->gateway->validate($p,$ref,'Subscription');
                if (empty($p['accepted']) || !empty($p['operations']) && end($p['operations'])['pending']) return;
                $replace=($s['data']['replacement_ref']??'')===$ref;
                $expected=$replace?($s['data']['replacement_id']??0):($s['data']['gateway_id']??0);
                if ((int)$p['id']!==(int)$expected) throw new \RuntimeException('Authorization reference mismatch.');
                if ($replace) {
                    $s['data']['gateway_id']=(int)$p['id']; $s['data']['auth_ref']=$ref;
                    $s['data']['replacement_id']=0; $s['data']['replacement_ref']=''; $s['data']['replacement_intent']=0;
                    $this->email($s['id'],'card:'.$p['id'],'Gjaldskort dagført','Gjaldsheimildin er dagførd. Hetta er ikki ein gjaldsváttan.'.$this->accessBody($s['id']));
                }
                $s['data']['authorized']=true; $this->store->save($s);
                if (!$replace && !$s['data']['paid_through'] && $s['data']['quote']['expires']>time()) $this->initial($s);
            });
            return;
        }
        $a=$this->store->find('attempt',$ref);
        if (!$a) throw new \DomainException('Unknown payment attempt.');
        $this->store->locked('sub:'.$a['owner'],function() use($a,$p) { $this->apply($this->store->get($a['id']),$p); });
    }
    public function initial(array $s): void {
        Gateway::assertOwns($s);
        if (empty($s['data']['authorized']) || $s['data']['quote']['expires']<=time()) return;
        $q=$s['data']['quote'];
        $order=$this->store->find('order',$s['id'].':'.$q['key']);
        if (!$order) $order=$this->store->create('order',$s['id'].':'.$q['key'],'unpaid',$q+['initial'=>true,'due'=>time(),'consumed'=>0,'attempts'=>0,'currency'=>'DKK','terms'=>$s['data']['terms_version'],'product'=>$s['data']['product'],'terms_text'=>$s['data']['terms_text']??''],$s['id']);
        if (!$order['data']['attempts']) $this->charge($s,$order);
    }
    public function charge(array $s,array $order): void {
        Gateway::assertOwns($s);
        if (Gateway::production() && !Gateway::liveEnabled()) throw new \RuntimeException('Live payments disabled.');
        if ($order['state']==='paid' || $order['data']['amount']<1 || ($s['data']['end'] && $s['data']['end']<=time())) return;
        foreach ($this->store->list('attempt',$s['id']) as $a) if ($a['data']['order']===$order['id'] && in_array($a['state'],['sending','uncertain','pending','authorized'],true)) return;
        $ref='bt'.bin2hex(random_bytes(8));
        $a=$this->store->create('attempt',$ref,'sending',['order'=>$order['id'],'amount'=>$order['data']['amount'],'gateway_subscription'=>$s['data']['gateway_id'],'at'=>time()],$s['id']);
        $order['data']['attempts']++; $order['data']['last_attempt']=time(); $this->store->save($order);
        try {
            if ($this->verifyTestAuthorization || Gateway::production()) {
                $authorization=$this->gateway->request('/subscriptions/'.$s['data']['gateway_id']);
                $this->gateway->validate($authorization,$s['data']['auth_ref']??$s['ref'],'Subscription');
                if ((int)($authorization['id']??0)!==(int)$s['data']['gateway_id']) throw new \RuntimeException('Authorization ID mismatch.');
                if (empty($authorization['accepted'])) throw new \RuntimeException('Accepted authorization required.');
            }
            $p=$this->gateway->request('/subscriptions/'.$s['data']['gateway_id'].'/recurring','POST',['order_id'=>$ref,'amount'=>$order['data']['amount'],'auto_capture'=>true]);
            $this->apply($a,$p);
        } catch (\Throwable $e) {
            // Re-read: a successful apply must never be overwritten by an email error.
            $a=$this->store->get($a['id']);
            if ($a['state']==='sending') { $a['state']='uncertain'; $a['data']['review']=true; $this->store->save($a); }
            $this->store->audit('payment_requires_reconciliation',$s['id'],['attempt'=>$a['id']]);
        }
    }
    public function apply(array $a,array $p): void {
        $this->gateway->validate($p,$a['ref']);
        $o=$this->store->get($a['data']['order']); $s=$this->store->get($a['owner']); Gateway::assertOwns($s);
        if (!empty($a['data']['provider_id']) && (int)$a['data']['provider_id']!==(int)$p['id']) throw new \RuntimeException('Payment reference mismatch.');
        $a['data']['provider_id']=(int)$p['id'];
        foreach ($p['operations']??[] as $op) if (in_array($op['type']??'',['authorize','capture','recurring'],true) && (int)($op['amount']??-1)!==$o['data']['amount']) throw new \RuntimeException('Payment amount mismatch.');
        $captured=Rules::captured($p);
        if ($captured>$o['data']['amount']) throw new \RuntimeException('Overpayment requires review.');
        if ($captured===$o['data']['amount']) {
            $a['state']='captured'; $this->store->save($a);
            if ($o['state']==='paid' && !empty($o['data']['paid_attempt']) && $o['data']['paid_attempt']!==$a['id']) {
                $s['data']['review']='Duplicate captured attempts require refund review.'; $this->store->save($s); return;
            }
            // Replays repair an interrupted paid-order transition, but do not regress completed fulfillment.
            $o['state']='paid'; $o['data']['paid_at']=$o['data']['paid_at']??time(); $o['data']['paid_attempt']=$a['id']; $this->store->save($o);
            if (($s['data']['end'] && $s['data']['end']<=time()) || $o['data']['end']<=time()) {
                $s['data']['review']='Late capture: paid period ended; review coverage/refund.'; $this->store->save($s);
                $this->store->audit('late_capture_review',$s['id'],['order'=>$o['id']]); return;
            }
            $s['state']=$s['data']['end']?'cancellation_scheduled':'active';
            if ($s['data']['paid_through']>$o['data']['end']) return;
            $s['data']['paid_through']=$o['data']['end']; $s['data']['next_due']=$o['data']['end'];
            if ($s['data']['key_action']==='disable_pending' || $s['data']['key_action']==='disabled') $s['data']['key_action']='enable_pending';
            if ($o['data']['initial'] && $s['data']['handover']==='not_due') $s['data']['handover']='pending_customer_service';
            $this->store->save($s);
            $body=$s['data']['product']['name'].' · '.$s['data']['plate']."\n".number_format($o['data']['amount']/100,2,',','.')." DKK við 25% MVG (MVG ".number_format($o['data']['vat']/100,2,',','.').")\nFrá ".Rules::local($o['data']['coverage_start'])->format('d-m-Y').' til '.Rules::local($o['data']['end']-1)->format('d-m-Y')."\nBílegging: ".$o['id']."\nNæsta vanliga mánaðargjald: ".number_format($s['data']['base']/100,2,',','.')." kr. tann ".Rules::local($o['data']['end'])->format('d-m-Y')."\n";
            if ($o['data']['initial']) {
                $body.="Tú kanst heinta tín talgilduga lykil í móttøkuni í Vaskihøllini. Minst til at goyma teldupostin við innritan, og tínari 6-tals kotu\nInnritan er trygga slóðin, ikki eitt loyniorð.\n";
                if (!empty($o['data']['terms_text'])) $body.="Galdandi sølutreytir (".$o['data']['terms']."):\n".$o['data']['terms_text']."\n\n";
                $body.="Uppsøgn: verandi mánaður og næsti mánaður.\nPrísir eru við 25% MVG.\nSølutreytir: ".home_url('/solutreytir/')."\n";
            }
            $this->email($s['id'],'receipt:'.$o['id'],$o['data']['initial']?'Títt hald hjá Bilvask.fo er virkið':'Gjaldsváttan',$body.$this->accessBody($s['id']));
            if ($o['data']['initial']) $this->email($s['id'],'handover','Pending Customer Service',"Paid ".(Gateway::staging()?"TEST ":"")."order ".$o['id']."\n".$s['data']['name'].' '.$s['data']['surname']."\n".$s['data']['phone']."\n".$s['data']['email']."\n".$s['data']['plate']."\n".admin_url('admin.php?page=bilvask-subscriptions'),true);
            return;
        }
        if ($a['state']==='captured' || $o['state']==='paid') return; // stale callback cannot reverse payment
        $pending=false; $authorized=false; $failed=false;
        foreach ($p['operations']??[] as $op) {
            if (!empty($op['pending'])) $pending=true;
            elseif (($op['type']??'')==='authorize' && ($op['qp_status_code']??'')==='20000') $authorized=true;
            elseif (in_array($op['type']??'',['authorize','capture','recurring'],true) && ($op['qp_status_code']??'')!=='20000') $failed=true;
        }
        if ($pending) $a['state']='pending';
        elseif ($failed) { $a['state']='failed'; $a['data']['retry_allowed']=Rules::retryAllowed($p); }
        elseif ($authorized) $a['state']='authorized';
        else $a['state']='pending';
        $this->store->save($a);
        if ($a['state']==='authorized') {
            if ($s['data']['end'] && $s['data']['end']<=time()) {
                $a['data']['review']=true; $this->store->save($a);
                $this->store->audit('authorization_after_termination',$s['id'],['attempt'=>$a['id']]);
                return;
            }
            // Explicit fallback capture, persisted before request; never repeat an uncertain capture.
            if (empty($a['data']['capture_requested'])) {
                $a['data']['capture_requested']=time(); $this->store->save($a);
                $this->gateway->request('/payments/'.$p['id'].'/capture','POST',['amount'=>$o['data']['amount']]);
            }
        }
        if ($a['state']==='failed') {
            $o['data']['retry_allowed']=$a['data']['retry_allowed']; $this->store->save($o);
            if (!$o['data']['initial'] && $s['state']!=='suspended' && $s['state']!=='ended') { $s['state']='payment_issue'; $this->store->save($s); }
            $deadline=Rules::local($o['data']['due']+259200)->format('d-m-Y H:i T');
            $text=$o['data']['initial']?'Fyrsta gjaldið eydnaðist ikki. Haldið er ikki virkið.':'Mánaðargjaldið fyri '.$o['data']['key'].' á '.number_format($o['data']['amount']/100,2,',','.').' kr. eydnaðist ikki. Freistin er '.$deadline.'. Dagfør kortið ella gjald útistandandi gjaldið.';
            if (!$o['data']['initial']) $text.=$a['data']['retry_allowed']?' Vit kunnu royna aftur '.Rules::local($o['data']['due']+86400)->format('d-m-Y H:i').' og '.Rules::local($o['data']['due']+172800)->format('d-m-Y H:i').'.':' Kortið ella gjaldsheimildin krevur tína hjálp. Vit royna ikki aftur sjálvvirkandi við hesum gjaldssvari.';
            $this->email($s['id'],'failure:'.$o['id'],'Gjaldstrupulleiki',$text.$this->accessBody($s['id']));
        }
    }
    public function reconcile(array $a): void {
        if (!empty($a['data']['provider_id'])) $this->apply($a,$this->gateway->request('/payments/'.$a['data']['provider_id']));
        else {
            $matches=$this->gateway->request('/payments?order_id='.rawurlencode($a['ref']));
            if (count($matches)===1 && ($matches[0]['order_id']??'')===$a['ref']) $this->apply($a,$matches[0]);
            else { $a['data']['review']=true; $this->store->save($a); } // absence is not permission to repeat
        }
    }
    public function cancel(int $id): void {
        $this->store->locked('sub:'.$id,function() use($id) {
            $s=$this->store->get($id); if ($s) Gateway::assertOwns($s); if ($s['data']['end']) return;
            $s['data']['end']=Rules::cancellationEnd(time()); $s['data']['cancelled_at']=time();
            if ($s['state']==='active') $s['state']='cancellation_scheduled';
            $this->store->save($s); $this->store->audit('cancellation_requested',$id);
            $this->email($id,'cancellation','Uppsøgn móttikin','Haldið endar '.Rules::local($s['data']['end']-1)->format('d-m-Y').'. Vanligt síðsta gjald verður kravt, um haldið ikki er steðgað.'.$this->accessBody($id));
        });
    }
    public function acceptRestart(int $id): void {
        $this->store->locked('sub:'.$id,function() use($id) {
            $s=$this->store->get($id); if ($s) Gateway::assertOwns($s); $offer=$s['data']['restart_offer']??null;
            if ($s['state']!=='suspended' || !$offer || $offer['expires']<=time() || $offer['end']<=time() || ($s['data']['end'] && $s['data']['end']<=time()) || empty($s['data']['authorized'])) throw new \DomainException('Uppskotið skal dagførast av kundatænastuni.');
            $ref=$id.':'.$offer['key'];
            $o=$this->store->find('order',$ref);
            if (!$o) $o=$this->store->create('order',$ref,'unpaid',$offer+['regular'=>$s['data']['base'],'percent'=>0,'coverage_start'=>Rules::local(time())->setTime(0,0)->getTimestamp(),'vat'=>Rules::roundRatio($offer['amount'],5),'initial'=>false,'due'=>time(),'consumed'=>2,'attempts'=>0,'currency'=>'DKK','terms'=>$s['data']['terms_version'],'product'=>$s['data']['product'],'reviewed_restart'=>true,'customer_accepted'=>time()],$id);
            $this->charge($s,$o);
        });
    }
    public function tick(bool $verifyTestAuthorization=false): void {
        if (!Gateway::supported() || Gateway::production() && !Gateway::liveEnabled()) throw new \RuntimeException('Billing disabled for this environment.');
        $this->verifyTestAuthorization=$verifyTestAuthorization;
        try { $this->store->locked('scheduler',function() {
            $cursor=(int)get_option(Gateway::option('cursor'),0); $started=time(); $errors=0;
            $batch=$this->store->page('subscription',$cursor,50);
            foreach ($batch as $candidate) {
                try { $this->store->locked('sub:'.$candidate['id'],function() use($candidate) { $record=$this->store->get($candidate['id']); if (empty($record['data']['qa_frozen'])) $this->process($record); }); }
                catch (\Throwable $e) { $errors++; $this->store->audit('scheduler_review',$candidate['id']); }
                $cursor=$candidate['id']; update_option(Gateway::option('cursor'),$cursor,false);
                if (time()-$started>=20) break;
            }
            if (!$batch || (count($batch)<50 && $cursor===end($batch)['id'])) update_option(Gateway::option('cursor'),0,false);
            update_option(Gateway::option('scheduler_errors'),$errors,false);
            update_option(Gateway::option('last_run'),time(),false);
        }); } finally { $this->verifyTestAuthorization=false; }
    }
    public function process(array $s): void {
        if (!Gateway::owns($s) || Gateway::production() && !Gateway::liveEnabled()) return;
        $now=time();
        foreach ($this->store->list('attempt',$s['id']) as $a) if (in_array($a['state'],['sending','uncertain','pending','authorized'],true)) {
            try { $this->reconcile($a); }
            catch (\Throwable $e) {
                // Provider availability cannot postpone local suspension or termination.
                $this->store->audit('reconciliation_pending',$s['id'],['attempt'=>$a['id']]);
            }
        }
        $s=$this->store->get($s['id']); Gateway::assertOwns($s);
        if ($s['data']['end'] && $s['data']['end']<=$now) {
            if ($s['state']!=='ended') { $s['state']='ended'; $s['data']['key_action']='disable_pending'; $this->store->save($s); $this->email($s['id'],'ended','Haldið er endað','Kundatænastan avgreiðir lykilin manuelt.'); }
            return;
        }
        foreach ($this->store->list('order',$s['id']) as $o) {
            if ($o['state']==='paid' || $o['data']['initial']) continue;
            if ($now >= $o['data']['due']+259200) {
                $this->suspend($s,$o);
                return;
            }
            $slot=Rules::retrySlot($o['data']['due'],$now,$o['data']['consumed']);
            if ($slot && !empty($o['data']['retry_allowed'])) {
                if (($o['data']['last_attempt']??0)>$now-86400) return;
                $o['data']['consumed']=$slot; $this->store->save($o); $this->charge($s,$o); return;
            }
        }
        if (!in_array($s['state'],['active','cancellation_scheduled'],true) || !$s['data']['next_due'] || $s['data']['next_due']>$now) return;
        $period=Rules::period($s['data']['next_due']);
        if ($period['end']<=$now) { $s['state']='suspended'; $s['data']['review']='Missed billing period: staff resolution; no catch-up burst.'; $s['data']['key_action']='disable_pending'; $this->store->save($s); return; }
        $ref=$s['id'].':'.$period['key']; if ($this->store->find('order',$ref)) return;
        $base=$s['data']['base'];
        if (!empty($s['data']['price_change']) && $s['data']['price_change']['effective']<=$period['start']) {
            $change=$s['data']['price_change']; $m=$this->store->find('mail',$s['id'].':'.$change['event']);
            if ($m && $m['state']==='transport_accepted') { $base=$change['price']; $s['data']['base']=$base; unset($s['data']['price_change']); $this->store->save($s); }
        }
        $discount=$this->percent($s['data']['plan'],'existing',$period['start']);
        $amount=Rules::monthly($base,$discount);
        $o=$this->store->create('order',$ref,'unpaid',$period+['amount'=>$amount,'regular'=>$base,'percent'=>$discount,'coverage_start'=>$period['start'],'vat'=>Rules::roundRatio($amount,5),'initial'=>false,'due'=>$period['start'],'consumed'=>0,'attempts'=>0,'currency'=>'DKK','terms'=>$s['data']['terms_version'],'product'=>$s['data']['product']],$s['id']);
        if ($now >= $period['start']+259200) {
            $s['data']['review']='Scheduler recovered after grace; reconcile billing with customer before recovery.';
            $this->suspend($s,$o); return;
        }
        $this->charge($s,$o);
    }
    private function suspend(array $s,array $order): void {
        if ($s['state']==='suspended') return;
        $s['state']='suspended'; $s['data']['key_action']='disable_pending'; $s['data']['suspended_at']=time();
        $this->store->save($s);
        $this->email($s['id'],'suspend:'.$order['id'],'Haldið er steðgað','Skuldin stendur við. Nýggj mánaðargjøld eru steðgað. Kundatænastan avgreiðir lykilin manuelt.'.$this->accessBody($s['id']));
    }
}
