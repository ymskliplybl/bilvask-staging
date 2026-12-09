<?php
/** Dependency-free contract tests, with an in-memory WordPress database/HTTP adapter. */
declare(strict_types=1);
namespace Bilvask\Subscriptions {
    // Deterministic clock for outage tests; no production simulation switch or API.
    function time(): int { return $GLOBALS['bv_test_now']??\time(); }
}
namespace {
define('ARRAY_A','ARRAY_A');
define('BILVASK_TEST_API_KEY','test-key');
define('BILVASK_TEST_PRIVATE_KEY','test-private');
define('BILVASK_TEST_MERCHANT_ID','1234');
$options=['bilvask_sub_checkout_enabled'=>true,'bilvask_sub_test_email'=>'intended@example.test','bilvask_sub_admin'=>'intended@example.test'];
$mails=[]; $requests=[]; $responses=[];
class TestDB {
    public string $prefix='wp_'; public int $insert_id=0; public array $rows=[]; public array $locks=[]; public array $contactRows=[]; public bool $contactTable=true;
    public function prepare(string $query,...$args): string {
        foreach ($args as $a) $query=preg_replace('/%[sd]/',is_int($a)?(string)$a:"'".str_replace("'","''",(string)$a)."'",$query,1);
        return $query;
    }
    public function insert($table,$data) {
        foreach ($this->rows as $r) if ($r['kind']===$data['kind'] && $r['reference']===$data['reference']) return false;
        $data['id']=++$this->insert_id; $this->rows[$this->insert_id]=$data; return 1;
    }
    public function update($table,$data,$where) { if (!isset($this->rows[$where['id']])) return false; $this->rows[$where['id']]=array_merge($this->rows[$where['id']],$data); return 1; }
    public function get_results(string $query,$format): array {
        if (str_contains($query,'FROM wp_wpml_mails')) {
            preg_match('/mail_id>(\d+)/',$query,$m); $after=(int)($m[1]??0);
            $rows=array_values(array_filter($this->contactRows,fn($r)=>$r['mail_id']>$after && \Bilvask\Subscriptions\ContactMailTemplates::kind($r['subject'],$r['headers']??[])!==''));
            usort($rows,fn($a,$b)=>$a['mail_id']<=>$b['mail_id']); return array_slice($rows,0,250);
        }
        $rows=array_values($this->rows);
        foreach (['id','kind','reference','owner'] as $field) if (preg_match('/\b'.$field.'=(?:\'(.*?)\'|(\d+))/',$query,$m)) $rows=array_values(array_filter($rows,fn($r)=>(string)$r[$field]===($m[1]!==''?$m[1]:$m[2])));
        if (preg_match('/\bid>(\d+)/',$query,$m)) $rows=array_values(array_filter($rows,fn($r)=>$r['id']>(int)$m[1]));
        usort($rows,str_contains($query,'ORDER BY id ASC')?fn($a,$b)=>$a['id']<=>$b['id']:fn($a,$b)=>$b['id']<=>$a['id']);
        if (preg_match('/LIMIT (\d+)/',$query,$m)) $rows=array_slice($rows,0,(int)$m[1]); return $rows;
    }
    public function get_row($query,$format) { return $this->get_results($query,$format)[0]??null; }
    public function esc_like($value) { return addcslashes($value,'_%'); }
    public function get_var($query) {
        if (str_starts_with($query,'SHOW TABLES LIKE')) return $this->contactTable?'wp_wpml_mails':null;
        if (preg_match("/GET_LOCK\('([^']+)'/",$query,$m)) { if (isset($this->locks[$m[1]])) return 0; $this->locks[$m[1]]=true; return 1; }
        if (preg_match("/RELEASE_LOCK\('([^']+)'/",$query,$m)) { unset($this->locks[$m[1]]); return 1; } return null;
    }
}
$wpdb=new TestDB();
function get_option($key,$default=false) { global $options; return $options[$key]??$default; }
function update_option($key,$value,$autoload=false) { global $options; $options[$key]=$value; }
function wp_json_encode($value) { return json_encode($value,JSON_THROW_ON_ERROR); }
function wp_salt($scheme) { return 'test-only-salt-'.$scheme; }
function wp_generate_uuid4() { return bin2hex(random_bytes(16)); }
function get_current_user_id() { return 0; }
function wp_parse_url($url,$component) { return parse_url($url,$component); }
function home_url($path='') { return ($GLOBALS['test_home_url']??'https://staging1795180219.bilvask.fo').$path; }
function admin_url($path='') { return home_url('/wp-admin/'.$path); }
function rest_url($path='') { return ($GLOBALS['test_rest_origin']??home_url()).'/wp-json/'.$path; }
function sanitize_email($value) { return trim($value); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/','',strtolower($value)); }
function is_email($value) { return filter_var($value,FILTER_VALIDATE_EMAIL)!==false; }
function is_wp_error($value) { return $value instanceof Exception; }
function wp_mail($to,$subject,$body,$headers=[]) { global $mails; $mails[]=compact('to','subject','body','headers'); return true; }
function wp_remote_request($url,$args) { global $requests,$responses; $requests[]=compact('url','args'); if (!$responses) throw new RuntimeException('Simulated timeout'); $response=array_shift($responses); return is_callable($response)?$response($url,$args):$response; }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return json_encode($r['body']); }
function remove_action(...$args) {}
function add_action(...$args) { $GLOBALS['test_actions'][$args[0]][]=$args[1]; }
function wp_timezone() { return new DateTimeZone('Atlantic/Faroe'); }
function plugins_url($path,$file='') { return home_url('/wp-content/plugins/bilvask-subscriptions/'.ltrim($path,'./')); }
function add_shortcode(...$args) {}
function esc_html($s) { return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8'); }
function esc_attr($s) { return esc_html($s); }
function esc_url($s) { return esc_html($s); }
function wp_unslash($s) { return $s; }
function sanitize_textarea_field($s) { return trim(strip_tags($s)); }
function selected($a,$b,$echo=true) { $v=(string)$a===(string)$b?'selected="selected"':''; if($echo) echo $v; return $v; }
function checked($a,$b=true,$echo=true) { $v=(bool)$a===(bool)$b?'checked="checked"':''; if($echo) echo $v; return $v; }
function absint($n) { return abs((int)$n); }
function current_user_can($capability) { return $GLOBALS['test_caps'][$capability]??false; }
function wp_nonce_field($action) { echo '<input type="hidden" name="_wpnonce" value="test">'; }
foreach (['Rules','Store','Gateway','MailTemplates','Engine'] as $class) require __DIR__.'/../wordpress/bilvask-subscriptions/includes/'.$class.'.php';
use Bilvask\Subscriptions\Rules;
use Bilvask\Subscriptions\Engine;
use Bilvask\Subscriptions\Gateway;
$count=0;
function check($condition,$message) { global $count; if (!$condition) throw new RuntimeException($message); $count++; echo "PASS $message\n"; }
function rejects(callable $fn,$message) { try { $fn(); } catch (Throwable $e) { check(true,$message); return; } check(false,$message); }
function at($date) { return (new DateTimeImmutable($date,new DateTimeZone('Atlantic/Faroe')))->getTimestamp(); }
function sub(Engine $e,string $state='active',array $extra=[]) {
    return $e->store->create('subscription','bs'.bin2hex(random_bytes(8)),$state,array_merge([
        'plan'=>'gull','product'=>['name'=>'Gull','price'=>44900],'base'=>44900,'email'=>'intended@example.test','name'=>'Test','surname'=>'Customer','phone'=>'123456','plate'=>'TEST01','pin_hash'=>password_hash('000123',PASSWORD_DEFAULT),
        'gateway_id'=>10,'authorized'=>true,'terms_version'=>'test','paid_through'=>0,'next_due'=>0,'handover'=>'not_due','key_action'=>'none','end'=>0,
        'quote'=>Rules::quote(44900,time())],$extra));
}
function order(Engine $e,array $s,int $due,bool $initial=false) {
    $p=Rules::period($due);
    return $e->store->create('order',$s['id'].':'.$p['key'],'unpaid',$p+['initial'=>$initial,'due'=>$due,'amount'=>44900,'vat'=>8980,'regular'=>44900,'percent'=>0,'consumed'=>0,'attempts'=>0,'coverage_start'=>$p['start']],$s['id']);
}
function payment(array $a,string $state='captured',int $amount=44900): array {
    return ['id'=>123,'merchant_id'=>1234,'type'=>'Payment','order_id'=>$a['ref'],'currency'=>'DKK','test_mode'=>true,
        'operations'=>[['type'=>$state==='captured'?'capture':'authorize','amount'=>$amount,'pending'=>$state==='pending','qp_status_code'=>$state==='failed'?'40000':'20000','aq_status_code'=>$state==='failed'?'40413':'000']]];
}
check(Rules::quote(44900,at('2026-12-10 12:00'))['amount']===31865,'December 10 proration = 318.65');
check(Rules::quote(44900,at('2028-02-29 12:00'))['amount']===1548,'Leap-month last-day proration');
check(Rules::quote(44900,at('2026-12-10 23:55'))['expires']===at('2026-12-11 00:00'),'Quote expires at local midnight');
check(Rules::cancellationEnd(at('2026-12-10'))===at('2027-02-01'),'December cancellation ends January');
check(Rules::cancellationEnd(at('2027-01-01'))===at('2027-03-01'),'January 1 cancellation includes February');
check(Rules::priceEffective(at('2026-12-10'))===at('2027-02-01'),'Price notice protects January final bill');
check(Rules::pin('000123')==='000123','Leading-zero PIN preserved');
rejects(fn()=>Rules::pin('123'),'Reject short PIN');
rejects(fn()=>Rules::quote(44900,time(),100),'Reject 100% free period');
rejects(fn()=>Rules::quote(1,at('2026-12-31'),99),'Reject zero after proration and rounding');
check(Rules::monthly(44900,20)===35920,'Monthly discount and integer arithmetic');
$campaign=['enabled'=>true,'audience'=>'new','start'=>100,'end'=>200,'percent'=>20];
check(Rules::discount($campaign,'new',100)===20 && Rules::discount($campaign,'existing',100)===0 && Rules::discount($campaign,'new',200)===0,'Discount audience and end-exclusive dates');
check(Rules::retrySlot(100,100+172900,0)===2,'Recovery consumes missed slots in one attempt');
check(Rules::retrySlot(100,100+259200,0)===0,'No automatic retry at grace deadline');
check(Rules::retrySlot(100,100+172900,2)===0,'Consumed retry cannot repeat');
$e=new Engine(); $s=sub($e); $o=order($e,$s,time());
$a=$e->store->create('attempt','testattempt','pending',['order'=>$o['id'],'at'=>time()],$s['id']);
$p=payment($a);
$e->apply($a,$p); $saved=$e->store->get($s['id']);
check($saved['state']==='active' && $e->store->get($o['id'])['state']==='paid','Only verified capture records paid entitlement');
$n=count($mails); $e->apply($a,$p); check(count($mails)===$n,'Repeated capture does not resend receipt');
rejects(fn()=>$e->apply($a,array_merge($p,['test_mode'=>false])),'Reject live provider payment');
rejects(fn()=>$e->apply($a,array_merge($p,['merchant_id'=>9])),'Reject wrong merchant');
rejects(fn()=>$e->apply($a,payment($a,'captured',44899)),'Reject wrong captured amount');
$raw=json_encode($p); $signature=hash_hmac('sha256',$raw,'test-private');
check($e->gateway->signed($raw,$signature)['id']===123,'Valid callback signature accepted');
rejects(fn()=>$e->gateway->signed($raw.' ',$signature),'Reject tampered callback');
$s2=sub($e,'pending_auth'); $o2=order($e,$s2,time(),true); $a2=$e->store->create('attempt','initialpending','pending',['order'=>$o2['id']],$s2['id']);
$e->apply($a2,payment($a2,'pending'));
check($e->store->get($s2['id'])['state']==='pending_auth','Pending payment cannot activate');
$e->apply($a2,payment($a2,'captured'));
$s2=$e->store->get($s2['id']); check($s2['data']['handover']==='pending_customer_service','Initial capture creates handover flag');
$s2['data']['handover']='completed'; $e->store->save($s2); $n=count($mails); $e->apply($a2,payment($a2,'captured'));
check($e->store->get($s2['id'])['data']['handover']==='completed' && count($mails)===$n,'Callback replay preserves completed handover');
$s3=sub($e,'payment_issue'); $o3=order($e,$s3,time()-259201); $e->process($s3); $s3=$e->store->get($s3['id']);
check($s3['state']==='suspended' && $s3['data']['key_action']==='disable_pending','Grace deadline suspends and flags manual key action');
$s4=sub($e,'suspended',['next_due'=>Rules::period(time())['start']]); $before=count($e->store->list('order',$s4['id'])); $e->process($s4);
check(count($e->store->list('order',$s4['id']))===$before,'Suspended subscription creates no new monthly debt');
$s5=sub($e,'suspended',['end'=>time()+86400,'next_due'=>Rules::period(time())['start']]); $e->process($s5);
check(!$e->store->list('order',$s5['id']),'Suspension billing pause overrides cancellation notice billing');
$old=Rules::period(time())['start']-86400; $s6=sub($e,'suspended'); $o6=order($e,$s6,$old); $a6=$e->store->create('attempt','oldpayment','pending',['order'=>$o6['id']],$s6['id']); $e->apply($a6,payment($a6));
check($e->store->get($s6['id'])['state']==='suspended' && $e->store->get($o6['id'])['state']==='paid','Old-period payment settles debt without current access');
$s7=sub($e,'ended',['end'=>time()-1]); $o7=order($e,$s7,time()); $a7=$e->store->create('attempt','endedpayment','pending',['order'=>$o7['id']],$s7['id']); $e->apply($a7,payment($a7));
check($e->store->get($s7['id'])['state']==='ended','Late capture never reactivates ended subscription');
$s8=sub($e); $o8=order($e,$s8,time()); $e->charge($s8,$o8);
$attempts=$e->store->list('attempt',$s8['id']); check(count($attempts)===1 && $attempts[0]['state']==='uncertain','Timeout persists attempt before HTTP request');
$e->charge($s8,$e->store->get($o8['id'])); check(count($e->store->list('attempt',$s8['id']))===1,'Uncertain payment blocks replacement charge');
$token=$e->token($s8['id'],'access'); check($e->consume($token,'access')===$s8['id'],'Email token explicitly consumed');
rejects(fn()=>$e->consume($token,'access'),'Replayed email token rejected');
$e->rate('example',1); rejects(fn()=>$e->rate('example',1),'Rate limit enforced');
$s9=sub($e,'active',['paid_through'=>Rules::period(time())['end']]); $e->cancel($s9['id']); $s9=$e->store->get($s9['id']); check($s9['state']==='cancellation_scheduled' && $s9['data']['end']===Rules::cancellationEnd(time()),'Cancellation records future effective end');
$n=count($mails); $e->cancel($s9['id']); check(count($mails)===$n,'Repeated cancellation creates no duplicate acknowledgement');
$first=$e->store->page('subscription',0,2); $second=$e->store->page('subscription',$first[1]['id'],2);
check(count($first)===2 && $second[0]['id']>$first[1]['id'],'Persistent scheduler pagination does not starve older subscriptions');
$hard=payment($a,'failed'); $hard['operations'][0]['aq_status_code']='40135';
check(!Rules::retryAllowed($hard) && Rules::retryAllowed(payment($a,'failed')),'Expired credential not retried; insufficient funds eligible');
$rs=sub($e,'active',['handover'=>'completed']); $ro=order($e,$rs,time());
$ra=$e->store->create('attempt','bt'.bin2hex(random_bytes(8)),'pending',['order'=>$ro['id'],'amount'=>44900],$rs['id']);
$recurring=payment($ra,'failed'); $recurring['operations'][0]['type']='recurring';
$recurring['operations'][0]['aq_status_code']='40000';
$e->apply($ra,$recurring);
check($e->store->get($ra['id'])['state']==='failed' && $e->store->get($rs['id'])['state']==='payment_issue','Terminal recurring rejection becomes failed/payment_issue rather than pending');
check(!Rules::retryAllowed($recurring),'Generic recurring rejection is not automatically retried');
$recurring['operations'][0]['aq_status_code']='40413';
check(Rules::retryAllowed($recurring),'Explicit insufficient-funds recurring decline is retryable');
$recurring['operations'][0]['pending']=true;
check(!Rules::retryAllowed($recurring),'Pending recurring response is not a permitted decline');
$rp=payment($ra,'pending'); $rp['operations'][0]['type']='recurring'; $e->apply($e->store->get($ra['id']),$rp);
check($e->store->get($ra['id'])['state']==='pending','Actual asynchronous recurring operation remains pending');
$wrong=$recurring; $wrong['operations'][0]['amount']=1;
rejects(fn()=>$e->apply($ra,$wrong),'Recurring operation amount mismatch rejected');
check(Rules::roundRatio(44900,5)===8980,'MVG included in 449 DKK is 89.80 DKK');

// Recovery during a provider outage must not postpone local grace/termination rules.
$sx=sub($e,'payment_issue'); $ox=order($e,$sx,time()-259201);
$ax=$e->store->create('attempt','outagepending','pending',['order'=>$ox['id'],'provider_id'=>456],$sx['id']);
$e->process($sx);
check($e->store->get($sx['id'])['state']==='suspended','Provider outage cannot extend the grace deadline');

$sx=sub($e,'ended',['end'=>time()-1]); $ox=order($e,$sx,time());
$ax=$e->store->create('attempt','endedauthorized','pending',['order'=>$ox['id']],$sx['id']);
$before=count($requests); $e->apply($ax,payment($ax,'authorized'));
check(count($requests)===$before,'No fallback capture request after effective termination');

$sx=sub($e,'verified',['authorized'=>false,'quote'=>array_merge(Rules::quote(44900,time()),['expires'=>time()-1])]);
$before=count($requests); rejects(fn()=>$e->authorize($sx['id']),'Expired signup quote requires renewed acceptance');
check(count($requests)===$before,'Expired quote sends no provider request');
$before=count($requests); $e->initial($sx);
check(!$e->store->list('order',$sx['id']) && count($requests)===$before,'Unauthorized or expired signup creates no bill');

$token=$e->token($sx['id'],'access');
rejects(fn()=>$e->consume($token,'verify'),'Email token cannot be used for a different purpose');
check($e->consume($token,'access')===$sx['id'],'Wrong-purpose attempt does not destroy valid access token');
$token=$e->token($sx['id'],'access',-1);
rejects(fn()=>$e->consume($token,'access'),'Expired access link rejected');

// Actual retry processing, with the HTTP adapter simulating provider replies.
$sx=sub($e,'payment_issue'); $ox=order($e,$sx,time()-172801);
$ox['data']['retry_allowed']=true; $ox['data']['last_attempt']=time()-172800; $e->store->save($ox);
$reply=function($url,$args) {
    $sent=json_decode($args['body'],true);
    return ['code'=>200,'body'=>['id'=>789,'merchant_id'=>1234,'type'=>'Payment','order_id'=>$sent['order_id'],'currency'=>'DKK','test_mode'=>true,
        'operations'=>[['type'=>'authorize','amount'=>$sent['amount'],'pending'=>false,'qp_status_code'=>'40000','aq_status_code'=>'40413']]]];
};
$responses=[$reply]; $before=count($requests); $e->process($sx);
check(count($requests)===$before+1 && $e->store->get($ox['id'])['data']['consumed']===2,'Missed retry windows produce only one eligible attempt');
$before=count($requests); $e->process($e->store->get($sx['id']));
check(count($requests)===$before,'Immediate repeat scheduler run cannot burst another retry');

$sx=sub($e,'payment_issue'); $ox=order($e,$sx,time()-259201); $ox['data']['retry_allowed']=true; $e->store->save($ox);
$before=count($requests); $e->process($sx);
check(count($requests)===$before && $e->store->get($sx['id'])['state']==='suspended','Expired grace suspends without automatic catch-up charge');

$sx=sub($e,'cancellation_scheduled',['end'=>time()-1]);
$ox=order($e,$sx,time()-86401); $ox['data']['retry_allowed']=true; $e->store->save($ox);
$before=count($requests); $e->process($sx);
check(count($requests)===$before && $e->store->get($sx['id'])['state']==='ended','Effective cancellation stops eligible retry requests');

// Price safeguards must be enforced by the charge calculation, not only its email text.
$sx=sub($e,'active',['next_due'=>Rules::period(time())['start'],
    'price_change'=>['price'=>49900,'effective'=>Rules::period(time())['start'],'event'=>'missing-notice']]);
$e->process($sx); $priced=$e->store->list('order',$sx['id']);
check($priced[0]['data']['amount']===44900,'Unsent price-change notice preserves accepted base price');
$sx=sub($e,'active',['next_due'=>Rules::period(time())['start'],
    'price_change'=>['price'=>49900,'effective'=>Rules::period(time())['start'],'event'=>'failed-notice']]);
$e->store->create('mail',$sx['id'].':failed-notice','failed',['event'=>'failed-notice'],$sx['id']);
$e->process($sx); $priced=$e->store->list('order',$sx['id']);
check($priced[0]['data']['amount']===44900,'Failed price-change notice cannot increase renewal');

$options['bilvask_sub_campaigns']=['gull'=>['enabled'=>true,'audience'=>'existing','start'=>0,'end'=>PHP_INT_MAX,'percent'=>20]];
$sx=sub($e,'active',['next_due'=>Rules::period(time())['start']]); $e->process($sx);
$priced=$e->store->list('order',$sx['id']);
check($priced[0]['data']['amount']===35920,'Existing-audience campaign applies to actual renewal order');
unset($options['bilvask_sub_campaigns']);

$input=['email'=>'intended@example.test','plan'=>'gull','name'=>'Fixture','surname'=>'Customer','phone'=>'000000','plate'=>'FIXTURE','pin'=>'000123','eligible'=>1,'terms'=>1];
$signup=$e->signup($input);
check($signup['state']==='unverified' && password_verify('000123',$signup['data']['pin_hash']),'Signup stores hashed PIN and awaits email verification');
check(!str_contains(json_encode($signup['data']),'000123'),'Plaintext PIN not persisted in signup record');
$verification=end($mails); check(str_contains($verification['body'],'000123'),'Signup email includes leading-zero identification code for customer reference');
$recorded=$e->store->find('mail',$signup['id'].':verify');
check(!str_contains($recorded['data']['body'],'000123') && str_contains($recorded['data']['body'],'[kota fjald]'),'Staff email history redacts identification code');
$beforeData=$signup['data']; $beforeState=$signup['state']; $beforeRequests=count($requests);
$e->changePin($signup['id'],'001234'); $changed=$e->store->get($signup['id']);
check(password_verify('001234',$changed['data']['pin_hash']) && !password_verify('000123',$changed['data']['pin_hash']),'PIN change replaces identification hash');
$afterData=$changed['data']; unset($beforeData['pin_hash'],$afterData['pin_hash']);
check($beforeData===$afterData && $changed['state']===$beforeState && count($requests)===$beforeRequests,'PIN change preserves subscription/payment data and makes no provider request');
check(str_contains(end($mails)['body'],'001234'),'PIN change emails updated leading-zero code');
check(!str_contains(json_encode($wpdb->rows),'001234'),'New plaintext code absent from records, audit and mail previews');
$beforeMail=count($mails); rejects(fn()=>$e->changePin($signup['id'],'123'),'Invalid PIN change rejected');
check(count($mails)===$beforeMail && password_verify('001234',$e->store->get($signup['id'])['data']['pin_hash']),'Invalid PIN leaves code and mail unchanged');
$before=count($requests); $e->process($signup); check(count($requests)===$before,'Unverified signup cannot trigger a scheduled charge');

$before=count($mails); $other=sub($e,'active',['email'=>'unapproved@example.invalid']);
$e->email($other['id'],'blocked','Test','Do not send');
check(count($mails)===$before,'Mail allowlist blocks unintended recipients');
$options['bilvask_sub_admin']='staff@example.test';
$e->email($other['id'],'admin_separate','Admin test','Alert',true);
check(end($mails)['to']==='staff@example.test','Admin alert uses its separately configured mailbox');
$staffCustomer=sub($e,'active',['email'=>'staff@example.test']); $before=count($mails);
$e->email($staffCustomer['id'],'customer_not_admin','Test','Blocked');
check(count($mails)===$before,'Admin mailbox does not expand customer test allowlist');
$options['bilvask_sub_admin']=''; $e->email($other['id'],'admin_empty','Test','Blocked',true);
check(count($mails)===$before,'Missing approved Admin mailbox blocks alert');
$options['bilvask_sub_admin']='intended@example.test';


$sx=sub($e,'suspended',['authorized'=>true,'key_action'=>'disabled']);
$p=Rules::period(time());
$sx['data']['restart_offer']=$p+['amount'=>14900,'expires'=>time()+600,'staff'=>1]; $e->store->save($sx);
$responses=[function($url,$args) { $d=json_decode($args['body'],true); return ['code'=>200,'body'=>payment(['ref'=>$d['order_id']],'captured',$d['amount'])]; }];
$e->acceptRestart($sx['id']); $sx=$e->store->get($sx['id']);
check($sx['state']==='active' && $sx['data']['key_action']==='enable_pending','Accepted paid restart restores entitlement, not physical key');
$before=count($requests); rejects(fn()=>$e->acceptRestart($sx['id']),'Repeated restart acceptance cannot bill an active subscription');
check(count($requests)===$before,'Repeated restart acceptance sends no duplicate charge');

$GLOBALS['bv_test_now']=at('2026-12-04 08:00');
$sx=sub($e,'active',['next_due'=>at('2026-12-01 00:00')]);
$before=count($requests); $e->process($sx);
check(count($requests)===$before && $e->store->get($sx['id'])['state']==='suspended','Scheduler returning after grace cannot send a late automatic first attempt');
unset($GLOBALS['bv_test_now']);

require __DIR__.'/../wordpress/bilvask-subscriptions/includes/Front.php';
require __DIR__.'/../wordpress/bilvask-subscriptions/includes/ContactMailTemplates.php';
require __DIR__.'/../wordpress/bilvask-subscriptions/includes/ContactMailLog.php';
require __DIR__.'/../wordpress/bilvask-subscriptions/includes/AdminWorkspace.php';
require __DIR__.'/../wordpress/bilvask-subscriptions/includes/Admin.php';
$_COOKIE=[]; $_GET=['plan'=>'gull']; $_POST=['name'=>'Preserved','surname'=>'Customer','email'=>'intended@example.test','phone'=>'000000','plate'=>'TEST00','pin'=>'000123','eligible'=>1,'pin_saved'=>1,'terms'=>1];
$front=new \Bilvask\Subscriptions\Front($e); $html=$front->render();
check(str_contains($html,'value="Preserved"') && str_contains($html,'value="TEST00"'),'Validation redisplay preserves non-sensitive signup answers');
check(str_contains($html,'value="000123"'),'Validation redisplay preserves the code the customer already saved');

$_POST=[]; $_GET=[];
$unpaidSub=sub($e,'verified',['paid_through'=>0,'quote'=>Rules::quote(44900,time())]);
$_COOKIE['bvsub_session']=$e->token($unpaidSub['id'],'session');
$unpaidHtml=$front->render();
check(str_contains($unpaidHtml,'gjaldið manglar') && str_contains($unpaidHtml,'Haldið er ikki virkið enn.'),'Verified unpaid checkout explicitly explains payment and activation remain incomplete');
check(str_contains($unpaidHtml,'Gjald og virkja test-haldið í Quickpay') && !str_contains($unpaidHtml,'name="bv_action" value="card"') && !str_contains($unpaidHtml,'name="bv_action" value="cancel"'),'Initial checkout offers payment without card replacement or cancellation controls');
$unpaidSub['data']['quote']['expires']=time()-1; $e->store->save($unpaidSub); $unpaidHtml=$front->render();
check(str_contains($unpaidHtml,'Dagfør prís og halt fram til gjald') && !str_contains($unpaidHtml,'name="bv_action" value="checkout"'),'Expired quote requires refresh and fresh amount acceptance before payment');
$frontHandle=new ReflectionMethod($front,'handle');
foreach (['card','cancel'] as $action) { $_POST=['bv_action'=>$action]; rejects(fn()=>$frontHandle->invoke($front),'Unpaid subscription cannot submit hidden customer action: '.$action); }
$_POST=[]; $_GET=['payment'=>'return'];
$returnSub=sub($e,'pending_auth');
$_COOKIE['bvsub_session']=$e->token($returnSub['id'],'session');
$beforeReturnRequests=count($requests); $beforeReturnMails=count($mails);
check(str_contains($front->render(),'data-payment-result="pending"'),'Payment return waits for provider confirmation instead of claiming success from redirect');
$waitingHtml=$front->render();
check(!str_contains($waitingHtml,'gjaldið manglar') && !str_contains($waitingHtml,'name="bv_action" value="checkout"') && !str_contains($waitingHtml,'name="bv_action" value="recover"'),'Pending provider return shows one waiting state without contradictory unpaid or repeat-payment controls');
check(str_contains($waitingHtml,'data-subscription="'.$returnSub['id'].'"'),'Return status identifies its authenticated subscription for safe page replacement');
$returnSub['state']='active'; $returnSub['data']['paid_through']=time()+3600;
$e->store->save($returnSub);
check(str_contains($front->render(),'data-payment-result="paid"'),'Same browser session sees verified paid state after asynchronous capture');
check(str_contains($front->render(),'name="bv_action" value="card"') && str_contains($front->render(),'name="bv_action" value="cancel"'),'Activated subscription retains card replacement and cancellation controls');
check($e->authorize($returnSub['id'])===home_url('/?bilvask-hald=1&payment=return'),'Repeated checkout on paid subscription returns confirmation without another charge');
$returnSub['data']['paid_through']=time()-1; $e->store->save($returnSub);
check(!str_contains($front->render(),'data-payment-result="paid"'),'Expired coverage cannot display a current payment success');
$returnSub['state']='pending_auth'; $returnSub['data']['review']='late capture'; $e->store->save($returnSub);
check(str_contains($front->render(),'data-payment-result="review"'),'Staff-review payment does not display as paid');
check(count($requests)===$beforeReturnRequests && count($mails)===$beforeReturnMails,'Refreshing return status cannot initiate charges or resend emails');
$_GET=['payment'=>'return','card_return'=>701];
$returnSub['state']='active'; $returnSub['data']['paid_through']=time()+3600; $returnSub['data']['gateway_id']=700; $returnSub['data']['authorized']=true; $returnSub['data']['replacement_id']=701; $returnSub['data']['replacement_intent']=time(); $returnSub['data']['replacement_ref']='brTest'; $returnSub['data']['review']=''; $e->store->save($returnSub);
$cardHtml=$front->render();
check(str_contains($cardHtml,'Vit vátta gjaldskortið') && str_contains($cardHtml,'data-payment-result="pending"') && !str_contains($cardHtml,'name="bv_action" value="card"'),'Card replacement return waits for stored provider confirmation and hides repeat card update');
$returnSub['data']['gateway_id']=701; $returnSub['data']['replacement_id']=0; $returnSub['data']['replacement_intent']=0; $e->store->save($returnSub);
check(str_contains($front->render(),'data-payment-result="card_updated"') && str_contains($front->render(),'Hetta er ikki ein nýggj gjaldsváttan.'),'Confirmed card replacement has its own success message without claiming another payment');
$_GET['card_return']=999;
check(str_contains($front->render(),'data-payment-result="review"'),'Unmatched card return cannot claim a confirmed update');
$responses=[['code'=>200,'body'=>['url'=>'https://payment.quickpay.net/subscriptions/test-link']]];
$returnSub['data']['replacement_id']=702; $returnSub['data']['replacement_ref']='brTest2';
$e->gateway->checkout($returnSub,true); $cardRequest=json_decode($requests[array_key_last($requests)]['args']['body'],true);
check(str_contains($cardRequest['continue_url'],'card_return=702'),'Replacement checkout return preserves the expected provider resource identity');
$_COOKIE=[]; $_GET=[];

$admin=new \Bilvask\Subscriptions\Admin($e);
$handle=new ReflectionMethod($admin,'handle');
$GLOBALS['test_caps']=['bilvask_subscriptions'=>true,'manage_options'=>false];
$_POST=['bv_admin'=>'settings'];
rejects(fn()=>$handle->invoke($admin),'Editor cannot change protected gateway settings');
$_POST=['bv_admin'=>'connection'];
rejects(fn()=>$handle->invoke($admin),'Editor cannot invoke protected gateway diagnostics');
$GLOBALS['test_caps']['manage_options']=true;
$responses=[['code'=>200,'body'=>[]]]; $before=count($requests); $handle->invoke($admin);
check(count($requests)===$before+1 && end($requests)['args']['method']==='GET' && str_ends_with(end($requests)['url'],'/subscriptions?page_size=1'),'Gateway connection check is read-only and creates no payment');
$responses=[['code'=>200,'body'=>[['merchant_id'=>999]]]];
rejects(fn()=>$handle->invoke($admin),'Connection check detects mismatched merchant ID');
$_POST=['bv_admin'=>'settings','admin_email'=>'intended@example.test','enable'=>1,'test_confirm'=>1];
$handle->invoke($admin);
check(get_option('bilvask_sub_test_email')==='intended@example.test','Blank test mailbox uses the explicitly configured Admin notification recipient');
$options['bilvask_sub_checkout_enabled']=false;
$GLOBALS['test_caps']['manage_options']=false;
$_POST=['bv_admin'=>'campaign','plan'=>'gull','enabled'=>1,'percent'=>'100','audience'=>'both','start'=>'2026-12-01','end'=>'2026-12-31'];
rejects(fn()=>$handle->invoke($admin),'Admin campaign validation rejects free periods');
$_POST['percent']='20'; $_POST['audience']='';
rejects(fn()=>$handle->invoke($admin),'Campaign requires an explicit audience');
$_POST['audience']='new'; $handle->invoke($admin);
check(get_option('bilvask_sub_campaigns')['gull']['audience']==='new','Editor can configure approved operational discount audience');
rejects(fn()=>$handle->invoke($admin),'Overlapping campaign cannot silently replace the accepted offer');
$_POST=['bv_admin'=>'campaign','plan'=>'gull']; $handle->invoke($admin);
check(empty(get_option('bilvask_sub_campaigns')['gull']),'Campaign can be explicitly disabled');

$sx=sub($e,'active',['paid_through'=>Rules::period(time())['end'],'handover'=>'pending_customer_service']);
$before=$e->store->get($sx['id']); $beforeRequests=count($requests); $beforeMail=count($mails);
$_POST=['bv_admin'=>'customer_details','subscription'=>$sx['id'],'name'=>'Anna','surname'=>'Test','phone'=>'+298 123456','plate'=>'ab 123','staff_note'=>'Call before collection','state'=>'ended','email'=>'unapproved@example.test','base'=>1]; $handle->invoke($admin);
$edited=$e->store->get($sx['id']);
check($edited['data']['name']==='Anna' && $edited['data']['plate']==='AB123' && $edited['data']['staff_note']==='Call before collection','Staff edits customer details and normalizes plate');
$expected=$before; foreach (['name','surname','phone','plate','staff_note','details_staff','details_at'] as $field) unset($expected['data'][$field],$edited['data'][$field]);
check($edited===$expected && count($requests)===$beforeRequests && count($mails)===$beforeMail,'Customer editor preserves verified email, PIN, agreement, payment and key state without provider requests or mail');
$_POST['name']=''; rejects(fn()=>$handle->invoke($admin),'Reject incomplete customer update');
check($e->store->get($sx['id'])['data']['name']==='Anna','Rejected customer edit is atomic');
$_POST=['bv_admin'=>'handover','subscription'=>$sx['id'],'key_reference'=>''];
rejects(fn()=>$handle->invoke($admin),'Handover requires a non-secret key reference');
$_GET=['view'=>'service']; ob_start(); $admin->screen(); $serviceUI=ob_get_clean();
check(str_contains($serviceUI,'Vátta útflýggjan') && str_contains($serviceUI,'name="key_reference"') && str_contains($serviceUI,'Umsit hald #'.$sx['id']),'Customer Service exposes handover form and management link');
$_GET=['view'=>'subscriptions','subscription'=>$sx['id']]; ob_start(); $admin->screen(); $detailUI=ob_get_clean();
check(str_contains($detailUI,'<details open ') && str_contains($detailUI,'name="staff_note"') && str_contains($detailUI,'value="customer_details"'),'Selected subscription opens directly with customer editor');
$_GET=[];
$_POST=['bv_admin'=>'handover','subscription'=>$sx['id'],'key_reference'=>'TEST-KEY']; $handle->invoke($admin);
$saved=$e->store->get($sx['id']);
check($saved['state']==='active' && $saved['data']['handover']==='completed','Staff handover completion leaves paid entitlement active');
rejects(fn()=>$handle->invoke($admin),'Handover cannot be completed twice');
$baseline=$e->store->get($sx['id']); $baselineMail=count($mails); $baselineRequests=count($requests); $baselineOrders=$e->store->list('order',$sx['id']);
foreach (['disable_pending'=>'disabled','enable_pending'=>'enabled'] as $pending=>$completed) {
    $_POST=['bv_admin'=>'key_request','subscription'=>$sx['id'],'key_task'=>$pending,'key_reason'=>'STAGING simulated key task']; $handle->invoke($admin);
    check($e->store->get($sx['id'])['data']['key_action']===$pending,'Staff creates physical key task: '.$pending);
    rejects(fn()=>$handle->invoke($admin),'Cannot replace a pending physical key task');
    $_POST=['bv_admin'=>'key_done','subscription'=>$sx['id'],'expected_key_action'=>$pending==='disable_pending'?'enable_pending':'disable_pending'];
    rejects(fn()=>$handle->invoke($admin),'Stale opposite key completion rejected');
    $_POST['expected_key_action']=$pending; $handle->invoke($admin);
    $current=$e->store->get($sx['id']); check($current['data']['key_action']===$completed,'Staff completes physical key task: '.$completed);
    $before=$baseline; foreach (array_keys($current['data']) as $field) if (str_starts_with($field,'key_')) unset($current['data'][$field],$before['data'][$field]);
    check($current===$before && $e->store->list('order',$sx['id'])===$baselineOrders && count($mails)===$baselineMail && count($requests)===$baselineRequests,'Key task preserves agreement, payment, orders and messages: '.$completed);
}
$unhanded=sub($e); $_POST=['bv_admin'=>'key_request','subscription'=>$unhanded['id'],'key_task'=>'enable_pending','key_reason'=>'Test'];
rejects(fn()=>$handle->invoke($admin),'No key task before handover');
$inactive=sub($e,'suspended',['handover'=>'completed']); $_POST['subscription']=$inactive['id'];
rejects(fn()=>$handle->invoke($admin),'Cannot request enable for suspended subscription');
$saved['state']='suspended'; $saved['data']['key_action']='disable_pending'; $e->store->save($saved);
$_POST=['bv_admin'=>'key_done','subscription'=>$saved['id'],'expected_key_action'=>'disable_pending']; $handle->invoke($admin); $saved=$e->store->get($saved['id']);
check($saved['state']==='suspended' && $saved['data']['key_action']==='disabled','Physical key completion never changes financial entitlement');
rejects(fn()=>$handle->invoke($admin),'Completed key task cannot be replayed');
$_POST=['bv_admin'=>'pin_check','subscription'=>$saved['id'],'pin'=>'000123']; $handle->invoke($admin);
check(!str_contains(json_encode($e->store->list('event',$saved['id'])),'000123'),'Staff PIN check does not log plaintext PIN');
$_POST=[]; $_GET=[];
$GLOBALS['test_caps']=['bilvask_subscriptions'=>true];
check(str_contains($front->render(),'value="intended@example.test"'),'Authenticated staff test form reuses the approved recipient');
$GLOBALS['test_caps']=[];
check(!str_contains($front->render(),'value="intended@example.test"'),'Public signup never exposes the configured test mailbox');
// Contact templates change presentation only, and retain exact original defaults.
$contactDefaults=\Bilvask\Subscriptions\ContactMailTemplates::defaults();
$originalHtml='<h1 style="font-size:24px;margin:4px 0 12px">'.$contactDefaults['customer']['title'].'</h1><p style="margin:0 0 20px">'.$contactDefaults['customer']['intro'].'</p><div>Ynsktur dagur: 01-12-2026. Ynskti dagurin er ikki váttaður.</div><p style="margin:20px 0 0">Vinarliga<br>Bilvask.fo</p>';
$mail=['to'=>'intended@example.test','subject'=>$contactDefaults['customer']['subject'],'message'=>$originalHtml,'headers'=>['Reply-To: info@bilvask.fo','Content-Type: text/html; charset=UTF-8'],'attachments'=>[]];
$defaultMail=\Bilvask\Subscriptions\ContactMailTemplates::apply($mail);
check($defaultMail['message']===$originalHtml && $defaultMail['subject']===$mail['subject'],'Unedited contact template preserves current wording and HTML byte-for-byte');
check($defaultMail['to']===$mail['to'] && array_slice($defaultMail['headers'],0,2)===$mail['headers'],'Template application preserves recipients, Reply-To and content type');
$edited=$contactDefaults['customer']; $edited['subject']='Edited contact test'; $edited['intro']='Edited introduction <script>unsafe</script>';
\Bilvask\Subscriptions\ContactMailTemplates::save('customer',$edited);
$changed=\Bilvask\Subscriptions\ContactMailTemplates::apply($mail);
check($changed['subject']==='Edited contact test' && str_contains($changed['message'],'Edited introduction') && !str_contains($changed['message'],'<script>'),'Contact subject and introduction use saved plain-text settings');
check(str_contains($changed['message'],'Ynsktur dagur: 01-12-2026. Ynskti dagurin er ikki váttaður.'),'Dynamic date and non-booking status survive contact template editing');
check(\Bilvask\Subscriptions\ContactMailTemplates::kind($changed['subject'],$changed['headers'])==='customer','Edited subjects retain contact identity for the unified email log');
check(\Bilvask\Subscriptions\ContactMailTemplates::kind($changed['subject'],serialize($changed['headers']))==='customer','Edited contact identity survives WP Mail Logging serialized headers');
check(\Bilvask\Subscriptions\ContactMailTemplates::kind('Edited subject',['X-Bilvask-Contact'=>'admin'])==='admin','WordPress normalized associative mail headers preserve contact identity');
check(\Bilvask\Subscriptions\ContactMailTemplates::kind('Edited subject',serialize(['X-Bilvask-Contact'=>'customer']))==='customer','Stored normalized headers remain readable after subject edits');
check(\Bilvask\Subscriptions\ContactMailTemplates::kind('Edited subject','From: test@example.test,\\nX-Bilvask-Contact: customer')==='customer','WP Mail Logging literal newline header separators preserve contact identity');
$unrelated=['subject'=>'Another mail','message'=>'Unchanged','headers'=>[]];
check(\Bilvask\Subscriptions\ContactMailTemplates::apply($unrelated)===$unrelated,'Unrelated and subscription emails are not changed by contact template filter');
$edited['subject']="Bad\nBcc: other@example.test";
rejects(fn()=>\Bilvask\Subscriptions\ContactMailTemplates::save('customer',$edited),'Contact template subject rejects header injection');
\Bilvask\Subscriptions\ContactMailTemplates::save('customer',$contactDefaults['customer']);
check(\Bilvask\Subscriptions\ContactMailTemplates::apply($mail)['message']===$originalHtml,'Saving original contact defaults restores exact original output');
// Read-only unified mail projection, including historical contact records.
$wpdb->contactRows=[
    ['mail_id'=>18,'timestamp'=>'2026-11-30 17:09:30','receiver'=>'admin@example.test','subject'=>\Bilvask\Subscriptions\ContactMailLog::ADMIN_SUBJECT,'message'=>'<p>Contact test</p><script>alert(1)</script>','error'=>''],
    ['mail_id'=>19,'timestamp'=>'2026-11-30 17:09:32','receiver'=>'intended@example.test','subject'=>\Bilvask\Subscriptions\ContactMailLog::CUSTOMER_SUBJECT,'message'=>'<p>Confirmation</p>','error'=>null],
    ['mail_id'=>20,'timestamp'=>'2026-11-30 17:10:00','receiver'=>'intended@example.test','subject'=>\Bilvask\Subscriptions\ContactMailLog::CUSTOMER_SUBJECT,'message'=>'Failed attempt','error'=>'SMTP refused'],
    ['mail_id'=>21,'timestamp'=>'2026-11-30 17:11:00','receiver'=>'other@example.test','subject'=>'Private unrelated mail','message'=>'Do not expose','error'=>''],
];
$beforeMails=count($mails); $beforeRecords=count($wpdb->rows);
$contacts=\Bilvask\Subscriptions\ContactMailLog::records();
check(count($contacts)===3,'Unified mail log reads both contact Admin and customer history and excludes unrelated mail');
check($contacts[0]['state']==='transport_accepted' && $contacts[2]['state']==='failed','Contact mail states match WP Mail Logging success/error semantics');
check(!str_contains($contacts[0]['data']['body'],'<script>'),'Contact preview strips active HTML before escaped rendering');
check(count($mails)===$beforeMails && count($wpdb->rows)===$beforeRecords,'Reading historical mail does not send or persist another message');
$merged=\Bilvask\Subscriptions\ContactMailLog::merge($e->store->list('mail'),$contacts);
check(count(array_filter($merged,fn($m)=>($m['data']['source']??'')==='contact'))===3,'Merged log preserves independent contact identities without duplicating subscription messages');
check(($merged[0]['data']['at']??0)>=(end($merged)['data']['at']??0),'Unified mail history sorts newest first');
$wpdb->contactTable=false;
check(\Bilvask\Subscriptions\ContactMailLog::records()===[],'Missing optional mail-log table leaves subscription history available');
$wpdb->contactTable=true;
// Operational workspace: preserve financial truth and prevent credential-link disclosure.

$GLOBALS['test_caps']=['bilvask_subscriptions'=>true];

\Bilvask\Subscriptions\MailTemplates::save('receipt','Hey {{customer}}: {{subject}}',"Hey {{customer}}\n{{message}}\nBilvask.fo");

$rendered=\Bilvask\Subscriptions\MailTemplates::render('receipt:123','Goldið','14,97 kr.',['name'=>'Anna','surname'=>'Test']);

check(str_contains($rendered['body'],'14,97 kr.') && str_contains($rendered['subject'],'Anna Test'),'Editable templates retain the engine-generated payment facts');

rejects(fn()=>\Bilvask\Subscriptions\MailTemplates::save('receipt','Receipt','Missing facts'),'Template editor cannot remove mandatory payment facts and links');

rejects(fn()=>\Bilvask\Subscriptions\MailTemplates::save('receipt','Receipt',"{{message}} {{unknown}}"),'Unknown template tokens are rejected');

rejects(fn()=>\Bilvask\Subscriptions\MailTemplates::save('receipt',"Injected\nBcc: other@example.test",'{{message}}'),'Template subject cannot inject mail headers');

$preview=\Bilvask\Subscriptions\MailTemplates::redact('Open https://staging.example/?bilvask-hald=1&access=SECRET and https://staging.example/?verify=SECRET2');

check(!str_contains($preview,'SECRET'),'Private email preview redacts both verification and management tokens');

$sx=sub($e); $e->email($sx['id'],'receipt:admin-ui','Receipt','Amount 14.97\nhttps://staging.example/?access=SECRET');

$m=$e->store->find('mail',$sx['id'].':receipt:admin-ui');

check(isset($m['data']['body']) && !str_contains($m['data']['body'],'SECRET') && str_contains(end($mails)['body'],'SECRET'),'Only the delivered email contains the private link; stored preview is redacted');

\Bilvask\Subscriptions\AdminWorkspace::observeEnquiries($e);

$hook=end($GLOBALS['test_actions']['wp_mail_succeeded']); $before=count($e->store->list('enquiry'));

$hook(['subject'=>'Unrelated private mail','message'=>'Must not be collected']);

check(count($e->store->list('enquiry'))===$before,'Enquiry observer ignores unrelated WordPress mail');

$hook(['subject'=>'Bilvask.fo – Nýggjur fyrispurningur av heimasíðuni','message'=>'<p>Anna</p><p>Contact question</p>','to'=>'intended@example.test']);

$beforeEdited=count($e->store->list('enquiry'));
$hook(['subject'=>'Edited Admin subject','message'=>'<p>Edited subject capture test</p>','headers'=>['X-Bilvask-Contact'=>'admin'],'to'=>'intended@example.test']);
check(count($e->store->list('enquiry'))===$beforeEdited+1,'Edited Admin subjects still produce enquiry records through normalized WordPress headers');
$r=$e->store->list('enquiry')[0];

check($r['state']==='new' && $r['data']['delivery']==='transport_accepted' && !str_contains($r['data']['body'],'<p>'),'Existing contact mail is observed as a private plain-text enquiry without resending');

$_POST=['bv_admin'=>'enquiry','enquiry'=>$r['id'],'state'=>'completed','note'=>'Called customer']; $handle->invoke($admin);

check($e->store->get($r['id'])['state']==='completed','Staff can complete and annotate an enquiry');

foreach (['overview','subscriptions','service','orders','products','templates','mail','enquiries','activity','settings'] as $view) {

    $_GET=['view'=>$view]; ob_start(); $admin->screen(); $ui=ob_get_clean();

    check(str_contains($ui,'bv-workspace') && str_contains($ui,'aria-current="page"') && !str_contains($ui,'?access=SECRET'),'Operational view renders safely: '.$view);

}

$_GET=[]; $_POST=[];

$resendSub=sub($e,'unverified'); $beforeMail=count($mails); $beforeRequests=count($requests);
$e->resendVerification($resendSub['id']);
check(count($mails)===$beforeMail+1 && str_contains($mails[array_key_last($mails)]['body'],'Vátta teldupost og halt fram'),'Targeted verification resend sends one formatted email');
check($e->store->get($resendSub['id'])['state']==='unverified' && count($requests)===$beforeRequests,'Verification resend never activates or requests a payment');
try { $e->resendVerification($returnSub['id']); check(false,'Reject resend for verified subscription'); } catch (DomainException $ex) { check(true,'Reject resend for verified subscription'); }
$_COOKIE=[]; $_POST=[];
$recoverySub=sub($e,'unverified'); $oldLink=$e->token($recoverySub['id'],'verify',-1);
$_GET=['verify'=>$oldLink]; $recoveryFront=new \Bilvask\Subscriptions\Front($e); $beforeRecoveryMails=count($mails); $beforeRecoveryRequests=count($requests);
$recoveryHtml=$recoveryFront->render();
check(str_contains($recoveryHtml,'Bið um nýggja teldupost leinkju') && !str_contains($recoveryHtml,'>Halt fram</button>'),'Expired verification page offers renewal instead of unusable continue button');
check(count($mails)===$beforeRecoveryMails,'Reading an expired link never sends mail');
$_POST=['bv_action'=>'renew_link','link_token'=>$oldLink,'link_purpose'=>'verify']; (new ReflectionMethod($recoveryFront,'handle'))->invoke($recoveryFront);
check(count($mails)===$beforeRecoveryMails+1 && str_contains($mails[array_key_last($mails)]['body'],'verify='),'Recovery sends one fresh verification link only to the matching unverified subscription');
check(str_contains($recoveryFront->render(),'Kanna tín teldupost') && !str_contains($recoveryFront->render(),'name="bv_action" value="renew_link"'),'Successful renewal replaces old token action with check-email confirmation');
$usedLink=$e->token($recoverySub['id'],'verify'); $e->consume($usedLink,'verify');
$_GET=['verify'=>$usedLink]; $_POST=[]; $usedFront=new \Bilvask\Subscriptions\Front($e);
check(str_contains($usedFront->render(),'Bið um nýggja teldupost leinkju') && !$e->linkUsable($usedLink,'verify'),'Used one-time links offer recovery and remain unusable for authentication');
$beforeInvalid=count($mails); $e->renewLink($oldLink,'access'); $e->renewLink(str_repeat('f',64),'verify');
check(count($mails)===$beforeInvalid,'Unknown or wrong-purpose recovery token cannot send mail');
$verifiedRecovery=sub($e,'verified'); $verifiedOld=$e->token($verifiedRecovery['id'],'verify',-1); $e->renewLink($verifiedOld,'verify');
check(str_contains($mails[array_key_last($mails)]['body'],'access='),'Already verified subscriber receives management link instead of another verification request');
check($e->store->get($recoverySub['id'])['state']==='unverified' && $e->store->get($verifiedRecovery['id'])['state']==='verified' && count($requests)===$beforeRecoveryRequests && empty($_COOKIE['bvsub_session']),'Link recovery creates no session, payment request or entitlement change');
$e->renewLink($oldLink,'verify'); $e->renewLink($oldLink,'verify');
rejects(fn()=>$e->renewLink($oldLink,'verify'),'Customer link recovery is limited per subscription');
$_GET=[]; $_POST=[];
$layout=\Bilvask\Subscriptions\MailTemplates::html('verify','Vátta <script>','Hey Anna'."\n\n".'Slóð: '.home_url('/?bilvask-hald=1&verify=SECRET')."\n\n".'<img src=x onerror=alert(1)>');
check(str_contains($layout,'max-width:600px') && str_contains($layout,'font:400 16px/1.65 Arial'),'Subscription email uses a responsive branded layout and readable typography');
check(!str_contains($layout,'<script>') && !str_contains($layout,'<img src=x'),'Email layout escapes customer and edited template content');
check(str_contains($layout,'Vátta teldupost og halt fram') && str_contains($layout,'verify=SECRET'),'Secure verification action remains usable in HTML email');
check(!str_contains($layout,'<script src') && !str_contains($layout,'<img '),'Email layout contains no remote tracking assets');
check(str_contains(file_get_contents(__DIR__.'/../wordpress/bilvask-subscriptions/includes/Engine.php'),"home_url('/solutreytir/')") && !str_contains(file_get_contents(__DIR__.'/../wordpress/bilvask-subscriptions/includes/Engine.php'),"file_get_contents(__DIR__.'/../terms.txt')"),'Receipts link to sales terms instead of emailing unfinished Markdown draft');

require __DIR__.'/../wordpress/bilvask-subscriptions/includes/Cron.php';
function register_rest_route($namespace,$route,$args) { $GLOBALS['qa_cron_route']=$args; }
class WP_REST_Response {
    public array $headers=[];
    public function __construct(public $data,public int $status) {}
    public function header($name,$value) { $this->headers[$name]=$value; }
}
$cronUrl=\Bilvask\Subscriptions\Cron::issue(); $cronKey=substr($cronUrl,strpos($cronUrl,'?key=')+5);
check(\Bilvask\Subscriptions\Cron::authorized($cronKey),'Scheduler accepts its generated secret');
check(get_option('bilvask_sub_cron_hash')!==$cronKey && strlen(get_option('bilvask_sub_cron_hash'))===64,'Scheduler stores only a secret hash');
check(!\Bilvask\Subscriptions\Cron::authorized('') && !\Bilvask\Subscriptions\Cron::authorized(str_repeat('a',64)),'Scheduler rejects missing/wrong secret');
update_option('bilvask_sub_cron_enabled',false); check(!\Bilvask\Subscriptions\Cron::authorized($cronKey),'Disabled scheduler rejects valid secret');
update_option('bilvask_sub_cron_enabled',true); \Bilvask\Subscriptions\Cron::issue(); check(!\Bilvask\Subscriptions\Cron::authorized($cronKey),'Rotating scheduler secret revokes old URL');
$wpdb=new TestDB(); $ce=new Engine(); $frozen=sub($ce,'active',['qa_frozen'=>true,'next_due'=>time()-86400]);
$beforeRequests=count($requests); $beforeMail=count($mails);
\Bilvask\Subscriptions\Cron::register($ce); $cronResult=($GLOBALS['qa_cron_route']['callback'])();
check($cronResult->status===200 && $cronResult->headers['Cache-Control']==='no-store, private, max-age=0' && get_option('bilvask_sub_cron_last_success')>0,'HTTP scheduler records success and disables caching');
check($ce->store->get($frozen['id'])===$frozen && count($requests)===$beforeRequests && count($mails)===$beforeMail,'Frozen QA fixtures are skipped without requests or messages');
$flag=new ReflectionProperty($ce,'verifyTestAuthorization'); $flag->setValue($ce,true);
$preflightSub=sub($ce); $preflightOrder=order($ce,$preflightSub,time());
$responses=[['code'=>200,'body'=>['id'=>10,'type'=>'Subscription','order_id'=>$preflightSub['ref'],'merchant_id'=>1234,'currency'=>'DKK','test_mode'=>false,'accepted'=>true]]];
$beforeRequests=count($requests); $ce->charge($preflightSub,$preflightOrder);
check(count($requests)===$beforeRequests+1 && $requests[array_key_last($requests)]['args']['method']==='GET','Unattended billing blocks live authorization before recurring POST');
$okSub=sub($ce); $okOrder=order($ce,$okSub,time());
$responses=[['code'=>200,'body'=>['id'=>10,'type'=>'Subscription','order_id'=>$okSub['ref'],'merchant_id'=>1234,'currency'=>'DKK','test_mode'=>true,'accepted'=>true]],function($url,$args) { $body=json_decode($args['body'],true); return ['code'=>201,'body'=>payment(['ref'=>$body['order_id']],'captured')]; }];
$beforeRequests=count($requests); $ce->charge($okSub,$okOrder);
check(count($requests)===$beforeRequests+2 && $ce->store->get($okOrder['id'])['state']==='paid','Verified test authorization allows a single unattended recurring charge');
$flag->setValue($ce,false);

// Production profile contracts: simulated adapters only, never contact a provider.
$GLOBALS['test_home_url']='https://bilvask.fo';
check(!Gateway::supported(),'Production hostname alone cannot activate payment module');
$beforeRequests=count($requests); rejects(fn()=>(new Gateway())->request('/subscriptions'),'Unconfigured live host makes no API request');
check(count($requests)===$beforeRequests,'Blocked live host has no network side effect');
define('BILVASK_SUB_ENVIRONMENT','production');
check(Gateway::production() && !Gateway::liveEnabled(),'Production profile defaults to live payments disabled');
check(Gateway::callbackUrl()==='https://bilvask.fo/wp-json/bilvask-sub/v1/callback','Production callback uses canonical HTTPS site origin');
$GLOBALS['test_rest_origin']='https://staging1795180219.bilvask.fo'; rejects(fn()=>Gateway::callbackUrl(),'Stale staging REST origin cannot receive production callback URL'); unset($GLOBALS['test_rest_origin']);
check(Gateway::secret('api_key')==='' && Gateway::secret('private_key')==='','Production never inherits staging credential constants/options');
check(!Gateway::checkoutEnabled(),'Copied staging checkout option cannot enable live checkout');
$_COOKIE=[]; $_GET=[]; $closedHtml=$front->render(); check(str_contains($closedHtml,'Mánaðarhald verður tøkt skjótt') && str_contains($closedHtml,'request_access') && !str_contains($closedHtml,'bv-signup'),'Closed live checkout retains customer access without exposing signup or test copy');
check(!\Bilvask\Subscriptions\Cron::authorized($cronKey),'Copied staging cron credential cannot authorize production');
rejects(fn()=>$e->tick(),'Production scheduler refuses disabled live release');
define('BILVASK_LIVE_API_KEY','simulated-current-account-key');
define('BILVASK_LIVE_PRIVATE_KEY','simulated-current-account-private');
define('BILVASK_LIVE_MERCHANT_ID','1234');
$beforeRequests=count($requests); rejects(fn()=>(new Gateway())->request('/subscriptions','POST',[]),'Live provider mutation blocked until release enablement');
check(count($requests)===$beforeRequests,'Disabled production write sends no provider request');
$livePayment=payment(['ref'=>'live-contract'],'captured'); $livePayment['test_mode']=false;
(new Gateway())->validate($livePayment,'live-contract'); check(true,'Production validates matching live resource');
$bad=$livePayment; $bad['test_mode']=true; rejects(fn()=>(new Gateway())->validate($bad,'live-contract'),'Production rejects test resource');
unset($bad['test_mode']); rejects(fn()=>(new Gateway())->validate($bad,'live-contract'),'Production rejects missing payment mode');
$bad=$livePayment; $bad['merchant_id']=999; rejects(fn()=>(new Gateway())->validate($bad,'live-contract'),'Production rejects foreign merchant');
$raw=json_encode($livePayment); $signature=hash_hmac('sha256',$raw,BILVASK_LIVE_PRIVATE_KEY);
check((new Gateway())->signed($raw,$signature)===$livePayment,'Live callbacks verify with environment-specific private key');
rejects(fn()=>(new Gateway())->signed($raw,hash_hmac('sha256',$raw,BILVASK_TEST_PRIVATE_KEY)),'Staging signing key cannot authenticate live callback');
$copied=sub($e); check(!Gateway::owns($copied),'Production rejects unstamped copied test subscription');
$copyToken=$e->token($copied['id'],'access'); rejects(fn()=>$e->consume($copyToken,'access'),'Copied staging token cannot grant live session');
check($e->store->find('token',hash('sha256',$copyToken))['state']==='unused','Rejected token is not consumed');
$beforeRequests=count($requests); $e->process($copied); check(count($requests)===$beforeRequests && !$e->store->list('order',$copied['id']),'Copied staging records cannot accrue live debt or charge');
define('BILVASK_SUB_LIVE_PAYMENTS',true);
check(!Gateway::checkoutEnabled(),'Live gate alone cannot enable checkout without terms/settings');
$options['bilvask_sub_live_checkout_enabled']=true;
$options['bilvask_sub_live_terms']=['approved'=>true,'version'=>'fixture','text'=>'STAGING TEST ONLY'];
check(!Gateway::checkoutEnabled(),'Placeholder terms cannot enable production checkout');
$options['bilvask_sub_live_terms']=['approved'=>true,'version'=>'fixture-2026','text'=>'SIMULATED APPROVED TERMS FOR CONTRACT TEST ONLY'];
$options['bilvask_sub_live_admin']='staff@example.test';
check((bool)Gateway::checkoutEnabled(),'Explicit live gate, own settings, credentials and approved terms permit checkout');
$liveHtml=$front->render(); check(str_contains($liveHtml,'bv-signup') && str_contains($liveHtml,'SIMULATED APPROVED TERMS FOR CONTRACT TEST ONLY') && !str_contains($liveHtml,'test-hald') && !str_contains($liveHtml,'test-treytir'),'Live signup renders final terms and normal customer wording');
$options['bilvask_sub_scheduler_errors']=99;
$liveCron=\Bilvask\Subscriptions\Cron::issue(); parse_str(parse_url($liveCron,PHP_URL_QUERY),$liveCronQuery);
check(\Bilvask\Subscriptions\Cron::authorized($liveCronQuery['key']) && !\Bilvask\Subscriptions\Cron::authorized($cronKey),'Live scheduler has independent credential namespace');
$liveInput=['email'=>'customer@example.test','plan'=>'gull','name'=>'Production','surname'=>'Fixture','phone'=>'000000','plate'=>'LIVEFIXTURE','pin'=>'000456','eligible'=>1,'terms'=>1];
$liveSub=$e->signup($liveInput);
check(Gateway::owns($liveSub) && $liveSub['data']['environment']==='production' && $liveSub['data']['merchant_id']==='1234','New production subscription binds mode, origin and merchant');
check($liveSub['data']['terms_version']==='fixture-2026' && $liveSub['data']['terms_text']===$options['bilvask_sub_live_terms']['text'],'Accepted terms copied into agreement');
check(end($mails)['to']==='customer@example.test' && !str_contains(end($mails)['subject'],'[BILVASK TEST]') && !str_contains(end($mails)['body'],'STAGING'),'Live customer mail delivered to own address without staging branding');
$liveSub['state']='verified'; $liveSub['data']['authorized']=true; $liveSub['data']['gateway_id']=10; $liveSub['data']['auth_ref']=$liveSub['ref']; $e->store->save($liveSub);
$responses=[['code'=>200,'body'=>['id'=>10,'type'=>'Subscription','order_id'=>$liveSub['ref'],'merchant_id'=>1234,'currency'=>'DKK','test_mode'=>true,'accepted'=>true]]];
$blockedOrder=order($e,$liveSub,time(),false); $beforeRequests=count($requests); $e->charge($liveSub,$blockedOrder);
check(count($requests)===$beforeRequests+1 && $e->store->get($blockedOrder['id'])['state']==='unpaid','Production verifies authorization mode before any recurring POST');
// A fresh agreement tests a real code path with a simulated live capture.
$liveInput['plate']='LIVEFIXTURE2';$paidSub=$e->signup($liveInput); $paidSub['state']='verified'; $paidSub['data']['authorized']=true; $paidSub['data']['gateway_id']=10; $paidSub['data']['auth_ref']=$paidSub['ref'];$e->store->save($paidSub);
$responses=[['code'=>200,'body'=>['id'=>10,'type'=>'Subscription','order_id'=>$paidSub['ref'],'merchant_id'=>1234,'currency'=>'DKK','test_mode'=>false,'accepted'=>true]],function($url,$args){$d=json_decode($args['body'],true);$p=payment(['ref'=>$d['order_id']],'captured',$d['amount']);$p['test_mode']=false;return ['code'=>201,'body'=>$p];}];
$e->initial($paidSub);$liveOrders=$e->store->list('order',$paidSub['id']);$paidSub=$e->store->get($paidSub['id']);
check(count($liveOrders)===1 && $liveOrders[0]['state']==='paid' && $paidSub['state']==='active','Production initial capture activates exactly one order');
check($liveOrders[0]['data']['terms_text']==='SIMULATED APPROVED TERMS FOR CONTRACT TEST ONLY','Initial order retains immutable accepted terms text');
$receipt=$e->store->find('mail',$paidSub['id'].':receipt:'.$liveOrders[0]['id']);
check(str_contains($receipt['data']['body'],'SIMULATED APPROVED TERMS FOR CONTRACT TEST ONLY'),'Initial receipt supplies durable terms copy');
check(end($mails)['to']==='staff@example.test','Live handover notification uses production Admin mailbox');
$beforeRequests=count($requests); $e->initial($paidSub);check(count($requests)===$beforeRequests,'Repeated production initial processing does not charge again');

$beforeHandover=count(array_filter($e->store->list('mail',$paidSub['id']),fn($m)=>$m['data']['event']==='handover'));
$GLOBALS['bv_test_now']=$paidSub['data']['next_due']+5;
$responses=[['code'=>200,'body'=>['id'=>10,'type'=>'Subscription','order_id'=>$paidSub['ref'],'merchant_id'=>1234,'currency'=>'DKK','test_mode'=>false,'accepted'=>true]],function($url,$args){$d=json_decode($args['body'],true);$p=payment(['ref'=>$d['order_id']],'captured',$d['amount']);$p['test_mode']=false;return ['code'=>201,'body'=>$p];}];
$e->process($paidSub); $renewed=$e->store->get($paidSub['id']);$renewedOrders=$e->store->list('order',$paidSub['id']);
check(count($renewedOrders)===2 && $renewedOrders[0]['state']==='paid' && $renewedOrders[0]['data']['amount']===44900,'Live monthly renewal uses full price and verified live authorization');
check(count(array_filter($e->store->list('mail',$paidSub['id']),fn($m)=>$m['data']['event']==='handover'))===$beforeHandover,'Live renewal does not repeat first-key handover notification');
$beforeRequests=count($requests);$e->process($renewed);check(count($requests)===$beforeRequests,'Repeated live renewal processing is idempotent');
$GLOBALS['test_caps']['manage_options']=true; ob_start();$admin->settings();$liveAdminHtml=ob_get_clean(); $GLOBALS['test_caps']['manage_options']=false;
check(str_contains($liveAdminHtml,'Protected production configuration') && str_contains($liveAdminHtml,'live_confirm') && !str_contains($liveAdminHtml,'Intended test mailbox'),'Production settings use explicit live controls without staging recipient field');
$wrong=$paidSub;$wrong['data']['merchant_id']='999'; rejects(fn()=>$e->charge($wrong,$liveOrders[0]),'Changing merchant blocks old authorization instead of silently reusing it');
$_SERVER['HTTP_HOST']='unexpected.example';check(!Gateway::supported(),'Request hostname mismatch fails closed');unset($_SERVER['HTTP_HOST']);
$GLOBALS['test_home_url']='https://staging1795180219.bilvask.fo';
check(Gateway::staging() && !Gateway::production() && Gateway::secret('api_key')===BILVASK_TEST_API_KEY,'Production constants do not change staging mode or credentials');
rejects(fn()=>(new Gateway())->validate($livePayment,'live-contract'),'Staging still rejects live resources');
$GLOBALS['test_home_url']='http://bilvask.fo';check(!Gateway::supported(),'HTTP production origin fails closed');
$GLOBALS['test_home_url']='https://bilvask.fo.attacker.example';check(!Gateway::supported(),'Production lookalike hostname fails closed');
unset($GLOBALS['test_home_url']);

echo "\n$count assertions passed. Provider, database and mail adapters simulated; no network or live payments.\n";
}
