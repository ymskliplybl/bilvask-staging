<?php
/**
 * Plugin Name: Bilvask Lifecycle QA (temporary staging utility)
 * Version: 0.1.6
 * Description: Admin-only isolated lifecycle fixtures. Remove after acceptance.
 */
namespace Bilvask\Subscriptions {
    if (!defined('ABSPATH') || wp_parse_url(home_url(),PHP_URL_HOST)!=='staging1795180219.bilvask.fo') return;
    if (!function_exists(__NAMESPACE__.'\\time')) { function time(): int { return \BilvaskLifecycleQA\Clock::$now??\time(); } }
}
namespace BilvaskLifecycleQA {
use Bilvask\Subscriptions\{Engine,Gateway,Rules};
final class Clock { public static ?int $now=null; }
final class Lab {
    private static string $message='';
    public static function boot(): void {
        add_action('admin_menu',fn()=>add_submenu_page('bilvask-subscriptions','Lifecycle QA','Lifecycle QA','manage_options','bilvask-lifecycle-qa',[self::class,'screen']),30);
        add_action('admin_init',function() {
            if (($_GET['page']??'')!=='bilvask-lifecycle-qa' || ($_SERVER['REQUEST_METHOD']??'')!=='POST') return;
            if (!current_user_can('manage_options')) wp_die('Forbidden');
            check_admin_referer('bilvask_lifecycle_qa');
            try { self::act(); if (self::$message==='') self::$message='QA action completed.'; } catch (\Throwable $ex) { self::$message=$ex->getMessage(); }
            finally { Clock::$now=null; }
        });
    }
    private static function fixture(Engine $e,int $id): array {
        $s=$e->store->get($id);
        if (!$s || $s['kind']!=='subscription' || ($s['data']['lifecycle_qa']??'')!=='2026-12-09' || !str_starts_with($s['ref'],'bvqa')) throw new \RuntimeException('Only dedicated QA fixtures are allowed.');
        if (strtolower($s['data']['email'])!==strtolower(get_option('bilvask_sub_test_email',''))) throw new \RuntimeException('Approved test mailbox required.');
        return $s;
    }
    private static function act(): void {
        if (!Gateway::staging()) throw new \RuntimeException('Staging only.');
        $e=new Engine(); $action=sanitize_key($_POST['qa_action']??'');
        if ($action==='archive_tests') {
            global $wpdb;
            $ids=[4,9,18,31,42,53,77,96,103,126,142,167,171,196,202];
            $subs=$e->store->list('subscription');
            if (count($subs)!==count($ids)) throw new \RuntimeException('Expected exactly 15 known test subscriptions.');
            foreach ($subs as $s) if (!in_array($s['id'],$ids,true) || !in_array(strtolower($s['data']['email']),['info@mediatron.dk','info@bilvask.fo'],true) || !Gateway::owns($s)) throw new \RuntimeException('Unrecognized subscription: cleanup blocked.');
            $rows=$wpdb->get_results('SELECT * FROM '.$e->store->table.' WHERE id IN ('.implode(',',$ids).') OR owner IN ('.implode(',',$ids).')',ARRAY_A);
            foreach ($rows as $r) if (!in_array($r['kind'],['subscription','order','attempt','token','mail','event','session'],true)) throw new \RuntimeException('Unexpected related record type.');
            if (get_option('bilvask_qa_archive_030',false)!==false) throw new \RuntimeException('Archive already exists.');
            // Private recoverable snapshot; active identity/owner queries cannot match archived rows.
            if (!add_option('bilvask_qa_archive_030',$rows,'','no')) throw new \RuntimeException('Archive could not be saved.');
            $wpdb->query('START TRANSACTION');
            try {
                foreach ($rows as $r) if ($wpdb->update($e->store->table,['kind'=>'qa_archived','reference'=>'qa030:'.$r['id'],'owner'=>0,'state'=>'archived'],['id'=>$r['id']])===false) throw new \RuntimeException('Archive update failed.');
                $wpdb->query('COMMIT');
            } catch (\Throwable $ex) { $wpdb->query('ROLLBACK'); delete_option('bilvask_qa_archive_030'); throw $ex; }
            delete_option('bilvask_lifecycle_qa_ids'); delete_option('bilvask_lifecycle_qa_link');
            self::$message='Archived '.count($subs).' test subscriptions and '.count($rows).' total records. Restore control preserves original rows. Enquiries and settings unchanged.'; return;
        }
        if ($action==='restore_tests') {
            global $wpdb; $rows=get_option('bilvask_qa_archive_030',[]);
            if (!$rows) throw new \RuntimeException('No test archive.');
            $wpdb->query('START TRANSACTION');
            try { foreach ($rows as $r) { $id=$r['id']; unset($r['id']); if ($wpdb->update($e->store->table,$r,['id'=>$id])===false) throw new \RuntimeException('Restore failed.'); } $wpdb->query('COMMIT'); }
            catch (\Throwable $ex) { $wpdb->query('ROLLBACK'); throw $ex; }
            delete_option('bilvask_qa_archive_030'); self::$message='Restored original test records.'; return;
        }
        if (in_array($action,['release202_process','release202_inspect'],true)) {
            $s=$e->store->get(202);
            if (!$s || $s['kind']!=='subscription' || $s['data']['plate']!=='QA030' || $s['data']['name']!=='Release030' || strtolower($s['data']['email'])!==strtolower(get_option('bilvask_sub_test_email','')) || empty($s['data']['authorized'])) throw new \RuntimeException('Expected authorized release test #202 required.');
            $p=$e->gateway->request('/subscriptions/'.$s['data']['gateway_id']);
            $e->gateway->validate($p,$s['data']['auth_ref']??$s['ref'],'Subscription');
            if (empty($p['accepted'])) throw new \RuntimeException('Accepted test authorization required.');
            if ($action==='release202_process') {
                // Fixed boundary: repeating this control cannot advance into another month.
                Clock::$now=(new \DateTimeImmutable('2027-01-01 00:00:00',new \DateTimeZone('Atlantic/Faroe')))->getTimestamp();
                try { $e->store->locked('sub:202',function() use($e){$e->process($e->store->get(202));}); }
                finally { Clock::$now=null; }
                $e->store->audit('lifecycle_qa_release202',202,['period'=>'2027-01','adapter'=>'Quickpay-test']);
            }
            $out=[];
            foreach ($e->store->list('attempt',202) as $a) {
                if (empty($a['data']['provider_id'])) continue;
                $p=$e->gateway->request('/payments/'.$a['data']['provider_id']); $e->gateway->validate($p,$a['ref']);
                $out[]=['attempt'=>$a['id'],'provider'=>$p['id'],'test_mode'=>$p['test_mode'],'state'=>$p['state']??null,'operations'=>array_map(fn($op)=>array_intersect_key($op,array_flip(['type','amount','pending','qp_status_code','aq_status_code'])),$p['operations']??[])];
            }
            self::$message=wp_json_encode($out); return;
        }
        if ($action==='seed') {
            $mode=sanitize_key($_POST['mode']??''); if (!in_array($mode,['success','decline','temporary','decline_retest','cron_retry','cron_suspend'],true)) throw new \RuntimeException('Unknown scenario.');
            $ids=get_option('bilvask_lifecycle_qa_ids',[]); if (isset($ids[$mode])) throw new \RuntimeException('Fixture already exists; use its existing controls.');
            $parent=$e->store->get($mode==='decline_retest'?(int)($ids['decline']??0):77); if (!$parent || ($mode!=='decline_retest' && $parent['data']['plate']!=='QPTEST29')) throw new \RuntimeException('Expected artificial source record missing.');
            $p=$e->gateway->request('/subscriptions/'.$parent['data']['gateway_id']);
            $e->gateway->validate($p,$parent['data']['auth_ref']??$parent['ref'],'Subscription');
            if (empty($p['accepted'])) throw new \RuntimeException('Source test authorization not accepted.');
            $d=$parent['data'];
            foreach (['price_change','restart_offer','review','suspended_at','cancelled_at','replacement_id','replacement_ref','replacement_intent','details_at','details_staff','key_reference','key_reason','key_requested_at','key_requested_staff','key_action_at','key_action_staff'] as $field) unset($d[$field]);
            $due=Rules::period(\time())['start'];
            $d=array_replace($d,['name'=>'Lifecycle QA','surname'=>$mode,'plate'=>'BVQA'.strtoupper($mode),'phone'=>'716060','email'=>get_option('bilvask_sub_test_email'), 'paid_through'=>$due,'next_due'=>$due,'handover'=>'completed','key_action'=>'enabled','end'=>0,'staff_note'=>'Artificial prior-period fixture for lifecycle QA. No physical key.','lifecycle_qa'=>'2026-12-09','qa_mode'=>$mode,'qa_due'=>$due,'qa_source'=>77,'created'=>\time()]);
            $ref='bvqa'.bin2hex(random_bytes(6));
            if ($mode==='decline') { $d['authorized']=false; $d['gateway_id']=0; unset($d['auth_intent'],$d['auth_ref']); $d['quote']=Rules::quote($d['base'],\time()); }
            $s=$e->store->create('subscription',$ref,str_starts_with($mode,'cron_')?'payment_issue':($mode==='decline'?'verified':'active'),$d);
            if (str_starts_with($mode,'cron_')) {
                $period=Rules::period(\time()); $due=\time()-($mode==='cron_retry'?86400:259200)+60;
                $order=$e->store->create('order',$s['id'].':'.$period['key'],'unpaid',$period+['amount'=>$d['base'],'regular'=>$d['base'],'percent'=>0,'coverage_start'=>$period['start'],'vat'=>Rules::roundRatio($d['base'],5),'initial'=>false,'due'=>$due,'consumed'=>0,'attempts'=>1,'last_attempt'=>$due,'retry_allowed'=>$mode==='cron_retry','currency'=>'DKK','terms'=>$d['terms_version'],'product'=>$d['product'],'qa_seeded_failure'=>true],$s['id']);
                $e->store->create('attempt','bvqaseed'.bin2hex(random_bytes(6)),'failed',['order'=>$order['id'],'amount'=>$d['base'],'at'=>$due,'retry_allowed'=>$mode==='cron_retry','qa_seeded_failure'=>true],$s['id']);
            }
            $ids[$mode]=$s['id']; update_option('bilvask_lifecycle_qa_ids',$ids,false);
            $e->store->audit('lifecycle_qa_fixture',$s['id'],['mode'=>$mode,'seeded_prior_period'=>true]);
            return;
        }
        $s=self::fixture($e,absint($_POST['fixture']??0)); $id=$s['id'];
        if ($action==='authorize') { if ($s['data']['qa_mode']!=='decline') throw new \RuntimeException('Decline fixture only.'); $url=$e->authorize($id); update_option('bilvask_lifecycle_qa_link',$url,false); return; }
        if ($action==='prepare') {
            if ($s['data']['qa_mode']!=='decline' || empty($s['data']['authorized']) || $e->store->list('order',$id)) throw new \RuntimeException('New accepted test authorization required.');
            $p=$e->gateway->request('/subscriptions/'.$s['data']['gateway_id']); $e->gateway->validate($p,$s['data']['auth_ref'],'Subscription');
            if (empty($p['accepted'])) throw new \RuntimeException('Not accepted.');
            $s['state']='active'; $e->store->save($s); $e->store->audit('lifecycle_qa_prior_period_seeded',$id); return;
        }
        if ($action==='inspect') {
            $out=[];
            foreach ($e->store->list('attempt',$id) as $a) {
                if ($s['data']['qa_mode']==='temporary' || empty($a['data']['provider_id'])) continue;
                $p=$e->gateway->request('/payments/'.$a['data']['provider_id']); $e->gateway->validate($p,$a['ref']);
                $out[]=['id'=>$p['id'],'test_mode'=>$p['test_mode'],'accepted'=>$p['accepted']??null,'state'=>$p['state']??null,'operations'=>array_map(fn($op)=>array_intersect_key($op,array_flip(['type','amount','pending','qp_status_code','qp_status_msg','aq_status_code','aq_status_msg'])),$p['operations']??[])];
            }
            self::$message=wp_json_encode($out); return;
        }
        if ($action==='recover') {
            if ($s['state']!=='suspended' || $s['data']['qa_mode']!=='decline_retest') throw new \RuntimeException('Suspended real-decline fixture required.');
            $source=$e->store->get(77); $p=$e->gateway->request('/subscriptions/'.$source['data']['gateway_id']); $e->gateway->validate($p,$source['data']['auth_ref']??$source['ref'],'Subscription');
            if (empty($p['accepted'])) throw new \RuntimeException('Accepted test authorization required.');
            $orders=$e->store->list('order',$id); if (count($orders)!==1 || $orders[0]['state']!=='unpaid' || $orders[0]['data']['end']<=\time()) throw new \RuntimeException('Single current-period unpaid order required.');
            $s['data']['gateway_id']=$source['data']['gateway_id']; $s['data']['auth_ref']=$source['data']['auth_ref']??$source['ref']; $e->store->save($s);
            $e->store->locked('sub:'.$id,function() use($e,$id,$orders) { $e->charge($e->store->get($id),$orders[0]); });
            return;
        }
        if ($action==='freeze') {
            $s['data']['authorized']=false; $s['data']['next_due']=0; $s['data']['end']=\time(); $s['data']['qa_frozen']=true;
            $e->store->save($s); $e->store->audit('lifecycle_qa_frozen',$id); return;
        }
        if ($action==='process') {
            $hours=filter_var($_POST['hours']??null,FILTER_VALIDATE_INT);
            if (!in_array($hours,[0,23,24,47,48,71,72,744],true)) throw new \RuntimeException('Unsupported QA offset.');
            if (empty($s['data']['authorized'])) throw new \RuntimeException('Accepted authorization required.');
            if ($s['data']['qa_mode']!=='temporary') { $p=$e->gateway->request('/subscriptions/'.$s['data']['gateway_id']); $e->gateway->validate($p,$s['data']['auth_ref']??$s['ref'],'Subscription'); if (empty($p['accepted'])) throw new \RuntimeException('Test authorization required.'); }
            Clock::$now=$s['data']['qa_due']+$hours*3600;
            $filter=null;
            if ($s['data']['qa_mode']==='temporary') {
                // Explicit adapter-only scenario. Never sent to Quickpay, and never shared by another record.
                $filter=static function($pre,$args,$url) use($e,$id,$s) {
                    if (!str_starts_with($url,'https://api.quickpay.net/')) return $pre;
                    $body=json_decode($args['body']??'{}',true); $ref=$body['order_id']??'';
                    if (!preg_match('~/subscriptions/\d+/recurring$~',$url) || ($args['method']??'')!=='POST' || !$ref) throw new \RuntimeException('Unexpected simulator request.');
                    $a=$e->store->find('attempt',$ref); if (!$a || $a['owner']!==$id) throw new \RuntimeException('Simulator fixture mismatch.');
                    $p=['id'=>900000000+$a['id'],'order_id'=>$ref,'merchant_id'=>Gateway::secret('merchant_id'),'currency'=>'DKK','type'=>'Payment','test_mode'=>true,'operations'=>[['type'=>'recurring','amount'=>$body['amount'],'pending'=>false,'qp_status_code'=>'40000','aq_status_code'=>'40413','aq_status_msg'=>'EXPLICIT STAGING ADAPTER: insufficient funds']]];
                    return ['response'=>['code'=>201,'message'=>'QA simulated'],'headers'=>[],'body'=>wp_json_encode($p),'cookies'=>[]];
                };
                add_filter('pre_http_request',$filter,10,3);
            }
            try { $e->store->locked('sub:'.$id,function() use($e,$id){$e->process($e->store->get($id));}); }
            finally { if ($filter) remove_filter('pre_http_request',$filter,10); Clock::$now=null; }
            $e->store->audit('lifecycle_qa_process',$id,['offset_hours'=>$hours,'adapter'=>$s['data']['qa_mode']==='temporary'?'simulated':'Quickpay-test']); return;
        }
        throw new \RuntimeException('Unsupported action.');
    }
    private static function form(string $action,int $id=0,string $extra='',string $label='Run'): void {
        echo '<form method="post" style="display:inline-block;margin:8px">'; wp_nonce_field('bilvask_lifecycle_qa');
        echo '<input type="hidden" name="qa_action" value="'.esc_attr($action).'"><input type="hidden" name="fixture" value="'.$id.'">'.$extra.'<button class="button">'.esc_html($label).'</button></form>';
    }
    public static function screen(): void {
        if (!current_user_can('manage_options') || !Gateway::staging()) return;
        $e=new Engine(); echo '<div class="wrap"><h1>Lifecycle QA · staging only</h1><p>Temporary Admin-only test utility. Dedicated artificial records; no server clock change, no global scheduler run. Temporary-failure scenario uses a simulated HTTP adapter, not Quickpay.</p><p>'.esc_html(self::$message).'</p>';
        self::form('archive_tests',0,'','Archive 15 known test subscriptions');
        if (get_option('bilvask_qa_archive_030',[])) self::form('restore_tests',0,'','Restore archived test records');
        echo '<h2>Release 0.3.0 test #202 · fixed 1 January 2027</h2>';
        self::form('release202_process',202,'','Process #202 January test renewal');
        self::form('release202_inspect',202,'','Inspect #202 test provider');
        foreach (['success','decline','temporary','decline_retest','cron_retry','cron_suspend'] as $mode) self::form('seed',0,'<input type="hidden" name="mode" value="'.$mode.'">','Create '.$mode.' fixture');
        $url=get_option('bilvask_lifecycle_qa_link',''); if ($url) echo '<p><a href="'.esc_url($url).'">Open decline test-card authorization</a></p>';
        foreach (get_option('bilvask_lifecycle_qa_ids',[]) as $mode=>$id) {
            $s=self::fixture($e,(int)$id); $d=$s['data'];
            echo '<section style="padding:16px;background:white;margin:16px 0"><h2>'.esc_html($mode).' #'.$id.'</h2><p>'.esc_html(wp_json_encode(['state'=>$s['state'],'authorized'=>$d['authorized'],'handover'=>$d['handover'],'key_action'=>$d['key_action'],'paid_through'=>$d['paid_through'],'next_due'=>$d['next_due']])).'</p>';
            echo '<p><a href="'.esc_url(admin_url('admin.php?page=bilvask-subscriptions&view=subscriptions&subscription='.$id)).'">Manage fixture #'.$id.'</a></p>';
            if ($mode==='decline') { self::form('authorize',$id,'','Create/open decline authorization'); self::form('prepare',$id,'','Prepare accepted decline fixture'); }
            if ($mode==='decline_retest') self::form('recover',$id,'','Recover decline_retest with approved test authorization');
            self::form('inspect',$id,'','Inspect '.$mode.' provider'); self::form('freeze',$id,'','Freeze '.$mode.' fixture');
            foreach ([0,23,24,47,48,71,72,744] as $hours) self::form('process',$id,'<input type="hidden" name="hours" value="'.$hours.'">','Process '.$mode.' +'.$hours.'h');
            foreach (['order','attempt','mail'] as $kind) {
                echo '<h3>'.esc_html($kind).'</h3><pre>';
                foreach ($e->store->list($kind,$id) as $r) {
                    $data=array_intersect_key($r['data'],array_flip(['key','amount','vat','initial','due','consumed','attempts','retry_allowed','last_attempt','paid_at','order','provider_id','event','at']));
                    echo esc_html(wp_json_encode(['id'=>$r['id'],'ref'=>$r['ref'],'state'=>$r['state'],'data'=>$data],JSON_PRETTY_PRINT))."\n";
                }
                echo '</pre>';
            }
            echo '</section>';
        }
        echo '</div>';
    }
}
add_action('plugins_loaded',[Lab::class,'boot']);
}
