<?php
/** Dependency-free contract tests, with an in-memory WordPress database/HTTP adapter. */
declare(strict_types=1);
define('ARRAY_A','ARRAY_A');
define('BILVASK_TEST_API_KEY','test-key');
define('BILVASK_TEST_PRIVATE_KEY','test-private');
define('BILVASK_TEST_MERCHANT_ID','1234');
$options=['bilvask_sub_test_email'=>'intended@example.test','bilvask_sub_admin'=>'intended@example.test'];
$mails=[]; $requests=[]; $responses=[];
class TestDB {
    public string $prefix='wp_'; public int $insert_id=0; public array $rows=[]; public array $locks=[];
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
        $rows=array_values($this->rows);
        foreach (['id','kind','reference','owner'] as $field) if (preg_match('/\b'.$field.'=(?:\'(.*?)\'|(\d+))/',$query,$m)) $rows=array_values(array_filter($rows,fn($r)=>(string)$r[$field]===($m[1]!==''?$m[1]:$m[2])));
        if (preg_match('/\bid>(\d+)/',$query,$m)) $rows=array_values(array_filter($rows,fn($r)=>$r['id']>(int)$m[1]));
        usort($rows,str_contains($query,'ORDER BY id ASC')?fn($a,$b)=>$a['id']<=>$b['id']:fn($a,$b)=>$b['id']<=>$a['id']);
        if (preg_match('/LIMIT (\d+)/',$query,$m)) $rows=array_slice($rows,0,(int)$m[1]); return $rows;
    }
    public function get_row($query,$format) { return $this->get_results($query,$format)[0]??null; }
    public function get_var($query) {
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
function home_url($path='') { return 'https://staging1795180219.bilvask.fo'.$path; }
function admin_url($path='') { return home_url('/wp-admin/'.$path); }
function rest_url($path='') { return home_url('/wp-json/'.$path); }
function sanitize_email($value) { return trim($value); }
function sanitize_text_field($value) { return trim(strip_tags($value)); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/','',strtolower($value)); }
function is_email($value) { return filter_var($value,FILTER_VALIDATE_EMAIL)!==false; }
function is_wp_error($value) { return $value instanceof Exception; }
function wp_mail($to,$subject,$body) { global $mails; $mails[]=compact('to','subject','body'); return true; }
function wp_remote_request($url,$args) { global $requests,$responses; $requests[]=compact('url','args'); if (!$responses) throw new RuntimeException('Simulated timeout'); return array_shift($responses); }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_retrieve_body($r) { return json_encode($r['body']); }
foreach (['Rules','Store','Gateway','Engine'] as $class) require __DIR__.'/../wordpress/bilvask-subscriptions/includes/'.$class.'.php';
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
check(Rules::roundRatio(44900,5)===8980,'MVG included in 449 DKK is 89.80 DKK');
echo "\n$count assertions passed. Provider, database and mail adapters simulated; no network or live payments.\n";
