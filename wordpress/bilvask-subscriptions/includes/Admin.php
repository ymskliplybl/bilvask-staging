<?php
namespace Bilvask\Subscriptions;

final class Admin {
    private Engine $e;
    private string $notice='';
    public function __construct(Engine $e) {
        $this->e=$e;
        add_action('admin_menu',function() {
            add_menu_page('Bilvask subscriptions','Bilvask hald','bilvask_subscriptions','bilvask-subscriptions',[$this,'screen'],'dashicons-car',28);
        });
        add_action('admin_init',function() {
            if (($_GET['page']??'')!=='bilvask-subscriptions' || ($_SERVER['REQUEST_METHOD']??'')!=='POST') return;
            if (!current_user_can('bilvask_subscriptions')) wp_die('Forbidden');
            check_admin_referer('bilvask_sub_admin');
            try { $this->handle(); if ($this->notice==='') $this->notice='Saved. This is staging/test only.'; }
            catch (\Throwable $e) { $this->notice=$e->getMessage(); }
        });
    }
    private function form(string $action,string $label,string $fields=''): void {
        echo '<form method="post" style="margin:12px 0">'; wp_nonce_field('bilvask_sub_admin');
        echo '<input type="hidden" name="bv_admin" value="'.esc_attr($action).'">'.$fields.' <button class="button" type="submit">'.esc_html($label).'</button></form>';
    }
    private function input(string $name,string $value,string $type='text'): string {
        return '<input type="'.esc_attr($type).'" name="'.esc_attr($name).'" value="'.esc_attr($value).'" autocomplete="off">';
    }
    private function money(string $raw): int {
        if (!preg_match('/^\d{1,6}(?:[.,]\d{1,2})?$/D',$raw)) throw new \DomainException('Enter a positive price with at most two decimals.');
        $parts=explode('.',str_replace(',','.',$raw));
        $n=(int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
        if ($n<1) throw new \DomainException('No free periods.'); return $n;
    }
    private function handle(): void {
        $action=sanitize_key($_POST['bv_admin']??'');
        if ($action==='contact_template') {
            $key=sanitize_key($_POST['template']??'');
            ContactMailTemplates::save($key,wp_unslash($_POST));
            $this->e->store->audit('contact_template_updated',0,['template'=>$key]); return;
        }
        if ($action==='template') {
            MailTemplates::save(sanitize_key($_POST['template']??''),wp_unslash($_POST['subject']??''),wp_unslash($_POST['body']??''));
            $this->e->store->audit('template_updated',0,['template'=>sanitize_key($_POST['template']??'')]); return;
        }
        if ($action==='enquiry') {
            $r=$this->e->store->get(absint($_POST['enquiry']??0));
            if (!$r || $r['kind']!=='enquiry') throw new \DomainException('Enquiry not found.');
            $state=sanitize_key($_POST['state']??'');
            if (!in_array($state,['new','in_progress','completed'],true)) throw new \DomainException('Invalid enquiry state.');
            $r['state']=$state; $r['data']['note']=sanitize_textarea_field(wp_unslash($_POST['note']??''));
            $this->e->store->save($r); $this->e->store->audit('enquiry_updated',$r['id']); return;
        }
        if ($action==='connection') {
            if (!current_user_can('manage_options')) throw new \DomainException('Administrator required for gateway diagnostics.');
            foreach (['api_key','private_key','merchant_id'] as $key) if (!Gateway::secret($key)) throw new \DomainException('Missing saved '.str_replace('_',' ',$key).'. Enter it in protected settings.');
            // Read-only API access. No card authorization, payment or capture is created.
            $result=$this->e->gateway->request('/subscriptions?page_size=1');
            if (!array_is_list($result)) throw new \RuntimeException('Unexpected provider list response.');
            foreach ($result as $resource) if ((string)($resource['merchant_id']??'')!==Gateway::secret('merchant_id')) throw new \RuntimeException('API user and saved Merchant ID do not match.');
            $this->notice='Quickpay read-only connection successful. Saved keys are readable. Test-card authorization and signed callbacks still require a checkout test.';
            $this->e->store->audit('gateway_connection_checked',0); return;
        }
        if ($action==='settings') {
            if (!current_user_can('manage_options')) throw new \DomainException('Administrator required for gateway configuration.');
            $pending=[];
            foreach (['api_key','private_key','merchant_id'] as $key) {
                $value=trim(wp_unslash($_POST[$key]??''));
                if ($value!=='') $pending[$key]=$value;
            }
            $test=sanitize_email(wp_unslash($_POST['test_email']??''));
            $admin=sanitize_email(wp_unslash($_POST['admin_email']??''));
            if ($test==='') $test=$admin;
            if (!is_email($test) || !is_email($admin)) throw new \DomainException('Valid intended test and Admin recipients required.');
            if (strtolower($test)!==strtolower($admin)) throw new \DomainException('During staging both customer and Admin messages must use the same intended test mailbox.');
            $enabled=!empty($_POST['enable']);
            if ($enabled && (empty($pending['api_key']) && !Gateway::secret('api_key') || empty($pending['private_key']) && !Gateway::secret('private_key') || empty($pending['merchant_id']) && !Gateway::secret('merchant_id') || empty($_POST['test_confirm']))) throw new \DomainException('Confirm test-only merchant/card setup and all gateway fields before enabling checkout.');
            foreach ($pending as $key=>$value) Gateway::storeSecret($key,$value);
            update_option('bilvask_sub_test_email',$test,false); update_option('bilvask_sub_admin',$admin,false);
            update_option('bilvask_sub_checkout_enabled',$enabled,false);
            $this->e->store->audit('settings_updated',0,['checkout_enabled'=>$enabled]); return;
        }
        if ($action==='product') {
            $products=$this->e->products(); $key=sanitize_key($_POST['plan']??'');
            if (!isset($products[$key])) throw new \DomainException('Unknown product.');
            $price=$this->money(trim(wp_unslash($_POST['price']??'')));
            if (!trim($_POST['name']??'')) throw new \DomainException('Product name required.');
            $campaign=get_option('bilvask_sub_campaigns',[])[$key]??[];
            if (!empty($campaign['enabled'])) Rules::quote($price,Rules::local(time())->modify('last day of this month')->getTimestamp(),(int)$campaign['percent']);
            $products[$key]=['name'=>sanitize_text_field(wp_unslash($_POST['name'])),'description'=>sanitize_textarea_field(wp_unslash($_POST['description']??'')),'price'=>$price,'active'=>!empty($_POST['active'])];
            update_option('bilvask_sub_products',$products,false); $this->e->store->audit('product_updated',0,['plan'=>$key,'price'=>$price]); return;
        }
        if ($action==='campaign') {
            $key=sanitize_key($_POST['plan']??''); $products=$this->e->products();
            if (!isset($products[$key])) throw new \DomainException('Unknown product.');
            $all=get_option('bilvask_sub_campaigns',[]);
            if (empty($_POST['enabled'])) { unset($all[$key]); update_option('bilvask_sub_campaigns',$all,false); $this->e->store->audit('campaign_disabled',0,['plan'=>$key]); return; }
            $pct=filter_var($_POST['percent']??null,FILTER_VALIDATE_INT);
            $audience=sanitize_key($_POST['audience']??'');
            if ($pct===false || $pct<1 || $pct>=100 || !in_array($audience,['new','existing','both'],true)) throw new \DomainException('Choose 1–99% and an explicit audience. No free periods.');
            foreach (['start','end'] as $field) if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$_POST[$field]??'')) throw new \DomainException('Start/end dates required.');
            $start=new \DateTimeImmutable($_POST['start'].' 00:00:00',new \DateTimeZone('Atlantic/Faroe'));
            $end=new \DateTimeImmutable($_POST['end'].' 00:00:00',new \DateTimeZone('Atlantic/Faroe'));
            if ($start->format('Y-m-d')!==$_POST['start'] || $end->format('Y-m-d')!==$_POST['end'] || $end<$start) throw new \DomainException('Invalid campaign dates.');
            Rules::quote($products[$key]['price'],$start->modify('last day of this month')->getTimestamp(),$pct);
            // One campaign per product; never silently replace an active/future overlapping offer.
            if (!empty($all[$key]['enabled']) && $start->getTimestamp()<$all[$key]['end'] && $end->modify('+1 day')->getTimestamp()>$all[$key]['start']) throw new \DomainException('Overlapping campaign. Disable the existing campaign explicitly before replacement.');
            $all[$key]=['enabled'=>true,'audience'=>$audience,'percent'=>$pct,'start'=>$start->getTimestamp(),'end'=>$end->modify('+1 day')->getTimestamp()];
            update_option('bilvask_sub_campaigns',$all,false); $this->e->store->audit('campaign_created',0,['plan'=>$key,'campaign'=>$all[$key]]); return;
        }
        if ($action==='run') { $this->e->tick(); return; }
        $id=absint($_POST['subscription']??0); $s=$this->e->store->get($id);
        if (!$s || $s['kind']!=='subscription') throw new \DomainException('Subscription not found.');
        if ($action==='resend_verify') { $this->e->resendVerification($id); $this->notice='Verification email processed. Check the email log for delivery status.'; return; }
        if ($action==='cancel') { $this->e->cancel($id); return; }
        if ($action==='pin_check') {
            $this->e->rate('pin:'.$id.':'.get_current_user_id(),10);
            $ok=password_verify(Rules::pin((string)($_POST['pin']??'')),$s['data']['pin_hash']);
            $this->e->store->audit('pin_checked',$id,['matched'=>$ok]);
            $this->notice=$ok?'PIN matches. Entitlement: '.$s['state']:'PIN does not match.'; return;
        }
        $this->e->store->locked('sub:'.$id,function() use($id,$action) {
            $s=$this->e->store->get($id);
            if ($action==='handover') {
                if ($s['data']['handover']!=='pending_customer_service' || !$s['data']['paid_through']) throw new \DomainException('No paid handover task.');
                $s['data']['handover']='completed'; $s['data']['key_reference']=sanitize_text_field(wp_unslash($_POST['key_reference']??''));
                $s['data']['handover_at']=time(); $s['data']['handover_staff']=get_current_user_id();
            } elseif ($action==='key_done') {
                if (!in_array($s['data']['key_action'],['disable_pending','enable_pending'],true)) throw new \DomainException('No pending key action.');
                $s['data']['key_action']=$s['data']['key_action']==='disable_pending'?'disabled':'enabled';
                $s['data']['key_action_at']=time(); $s['data']['key_action_staff']=get_current_user_id();
            } elseif ($action==='reconcile') {
                foreach ($this->e->store->list('attempt',$id) as $a) if (in_array($a['state'],['pending','uncertain','sending','authorized'],true)) $this->e->reconcile($a);
                $this->e->store->audit('manual_reconciliation',$id); return;
            } elseif ($action==='price_notice') {
                if (!in_array($s['state'],['active','cancellation_scheduled','payment_issue','suspended'],true)) throw new \DomainException('Active agreement required.');
                $price=$this->money(trim(wp_unslash($_POST['new_price']??'')));
                if ($price<=$s['data']['base']) throw new \DomainException('Use this notice for a price increase only.');
                $event='price:'.bin2hex(random_bytes(6)); $effective=Rules::priceEffective(time());
                $s['data']['price_change']=['price'=>$price,'effective'=>$effective,'event'=>$event,'notified_at'=>time()];
                $this->e->store->save($s);
                $deadline=Rules::period(time())['end']-1;
                $body='Gamli prísurin: '.number_format($s['data']['base']/100,2,',','.').' kr. Nýggi prísurin: '.number_format($price/100,2,',','.').' kr. Báðir við 25% MVG. Galdandi frá '.Rules::local($effective)->format('d-m-Y').'. Sig upp í seinasta lagi '.Rules::local($deadline)->format('d-m-Y').' fyri at enda haldið áðrenn príshækkingina. Gamli prísurin er galdandi fram til tá.';
                $this->e->email($id,$event,'Fráboðan um príshækking',$body.$this->e->accessBody($id));
                $this->e->store->audit('price_notice',$id,['price'=>$price,'effective'=>$effective]); return;
            } elseif ($action==='restart_offer') {
                if ($s['state']!=='suspended' || ($s['data']['end'] && $s['data']['end']<=time())) throw new \DomainException('Suspended current agreement required.');
                $period=Rules::period(time());
                if ($this->e->store->find('order',$id.':'.$period['key'])) throw new \DomainException('Current period already has an order. Resolve that order first.');
                $amount=$this->money(trim(wp_unslash($_POST['amount']??'')));
                $s['data']['restart_offer']=$period+['amount'=>$amount,'expires'=>min(time()+1800,Rules::local(time())->modify('+1 day')->setTime(0,0)->getTimestamp()),'staff'=>get_current_user_id(),'at'=>time()];
                $this->e->email($id,'restart:'.time(),'Uppskot um at byrja aftur','Kundatænastan hevur fyrireikað eitt nýtt gjaldsuppskot. Kanna upphædd og tíðarskeið og vátta sjálv/ur, áðrenn gjald verður sent.'.$this->e->accessBody($id));
            } else throw new \DomainException('Unsupported operation.');
            $this->e->store->save($s); $this->e->store->audit($action,$id);
        });
    }
    public function screen(): void {
        if (!current_user_can('bilvask_subscriptions')) return;
        (new AdminWorkspace($this->e,$this))->screen($this->notice);
    }
    public function subscriptions(): void {
        echo '<h2>Subscriptions</h2><form method="get"><input type="hidden" name="page" value="bilvask-subscriptions"><input type="hidden" name="view" value="subscriptions"><label>Find plate, name, email or reference <input name="q" value="'.esc_attr($_GET['q']??'').'"></label><label> Status <select name="status"><option value="">All</option>';
        foreach (['active','payment_issue','suspended','cancellation_scheduled','ended','pending_customer_service'] as $status) echo '<option '.selected($_GET['status']??'',$status,false).' value="'.esc_attr($status).'">'.esc_html($status).'</option>';
        echo '</select></label><button class="button">Filter</button></form>';
        $query=strtolower(sanitize_text_field(wp_unslash($_GET['q']??''))); $status=sanitize_key($_GET['status']??'');
        $subs=AdminWorkspace::records($this->e->store,'subscription');
        foreach ($subs as $s) {
            $d=$s['data'];
            if (!empty($_GET['subscription']) && (int)$_GET['subscription']!==$s['id']) continue;
            $hay=strtolower(implode(' ',[$d['plate'],$d['email'],$d['name'],$d['surname'],$s['ref']]));
            if ($query && !str_contains($hay,$query)) continue;
            if ($status && $status!==$s['state'] && $status!==$d['handover']) continue;
            $hidden='<input type="hidden" name="subscription" value="'.$s['id'].'">';
            echo '<details style="background:white;border:1px solid #ccd0d4;padding:16px;margin:12px 0"><summary><strong>#'.$s['id'].' '.esc_html($d['plate'].' · '.$d['product']['name'].' · '.$s['state']).'</strong> — '.esc_html($d['handover'].' / '.$d['key_action']).'</summary><p>'.esc_html($d['name'].' '.$d['surname'].' · '.$d['phone'].' · '.$d['email']).'</p>';
            foreach (['paid_through','next_due','end'] as $field) if ($d[$field]) echo '<p>'.esc_html($field.': '.Rules::local($d[$field])->format('Y-m-d H:i T')).'</p>';
            if (!empty($d['review'])) echo '<p><strong>Review:</strong> '.esc_html($d['review']).'</p>';
            if ($s['state']==='suspended') echo '<p><strong>New monthly billing paused; existing debt retained. No back-billing.</strong></p>';
            if ($s['state']==='unverified') $this->form('resend_verify','Send váttanarteldupost aftur',$hidden);
            $this->form('pin_check','Check identification PIN',$hidden.$this->input('pin','','password'));
            if ($d['handover']==='pending_customer_service') $this->form('handover','Record chip-key handover completed',$hidden.'Non-secret key reference '.$this->input('key_reference',''));
            if (in_array($d['key_action'],['disable_pending','enable_pending'],true)) $this->form('key_done','Confirm manual '.$d['key_action'].' completed',$hidden);
            if (!$d['end']) $this->form('cancel','Record cancellation through next month',$hidden);
            $this->form('reconcile','Reconcile pending provider attempts',$hidden);
            $this->form('price_notice','Send protected price-increase TEST notice',$hidden.'New monthly total incl. MVG '.$this->input('new_price',''));
            if ($s['state']==='suspended') $this->form('restart_offer','Prepare reviewed current-period offer (customer must accept)',$hidden.'Reviewed positive amount incl. MVG '.$this->input('amount','').'<p>No automatic restart proration or charge. Offer expires in at most 30 minutes.</p>');
            echo '<h3>Orders / payments</h3><table class="widefat striped"><thead><tr><th>Order / period</th><th>Total incl. MVG</th><th>State</th><th>Attempts</th></tr></thead><tbody>';
            foreach ($this->e->store->list('order',$s['id']) as $o) echo '<tr><td>'.(int)$o['id'].' · '.esc_html($o['data']['key']).'</td><td>'.esc_html(number_format($o['data']['amount']/100,2,',','.')).' DKK</td><td>'.esc_html($o['state']).'</td><td>'.(int)$o['data']['attempts'].'</td></tr>';
            echo '</tbody></table><h4>Attempt references</h4>';
            foreach ($this->e->store->list('attempt',$s['id']) as $a) echo '<p>'.esc_html($a['ref'].' · '.$a['state'].' · provider '.($a['data']['provider_id']??'unknown')).'</p>';
            echo '<h4>Notifications</h4>';
            foreach ($this->e->store->list('mail',$s['id']) as $m) echo '<p>'.esc_html($m['data']['event'].' · '.$m['state'].' · '.$m['data']['to']).'</p>';
            echo '</details>';
        }
    }
    public function products(): void {
        echo '<h2>Mánaðarhald & avsláttur</h2><p>Prísir við 25% MVG. Vørubroytingar broyta ikki verandi avtalur. Príshækking verður fráboðað á haldinum við verndaðari freist.</p>';
        foreach ($this->e->products() as $key=>$p) {
            echo '<section class="bv-product"><h3>'.esc_html($p['name']).' · '.esc_html(number_format($p['price']/100,2,',','.')).' kr./mán.</h3>';
            $fields='<input type="hidden" name="plan" value="'.esc_attr($key).'"><div class="bv-form-grid"><label>Navn '.$this->input('name',$p['name']).'</label><label>Mánaðarprísur við MVG '.$this->input('price',number_format($p['price']/100,2,'.','')).'</label><label>Lýsing '.$this->input('description',$p['description']).'</label><label>Atkomilig<input type="checkbox" name="active" '.checked($p['active'],true,false).'></label></div>';
            $this->form('product','Goym vøru',$fields);
            $c=get_option('bilvask_sub_campaigns',[])[$key]??[];
            echo '<details><summary>Avsláttur · '.(!empty($c['enabled'])?esc_html($c['percent'].'% · '.$c['audience']):'eingin virkin avtala').'</summary><p>Ein avsláttur fyri hvørja vøru. Eingin samanseting. Óvirkja verandi avtalu áðrenn nýggja skarandi avtalu.</p>';
            $fields='<input type="hidden" name="plan" value="'.esc_attr($key).'"><label>Virkja avslátt<input type="checkbox" name="enabled" '.checked(!empty($c['enabled']),true,false).'></label><div class="bv-form-grid"><label>Prosent (1–99) '.$this->input('percent',(string)($c['percent']??20),'number').'</label><label>Hvør fær avslátt?<select name="audience"><option value="">Vel bólk</option>';
            foreach (['new'=>'Nýggj hald','existing'=>'Verandi hald','both'=>'Bæði nýggj og verandi'] as $value=>$label) $fields.='<option value="'.$value.'" '.selected($c['audience']??'',$value,false).'>'.$label.'</option>';
            $fields.='</select></label><label>Frá '.$this->input('start',!empty($c['start'])?Rules::local($c['start'])->format('Y-m-d'):'','date').'</label><label>Til og við '.$this->input('end',!empty($c['end'])?Rules::local($c['end']-1)->format('Y-m-d'):'','date').'</label></div>';
            $this->form('campaign','Goym avslátt / óvirkja',$fields); echo '</details></section>';
        }
    }
    public function settings(): void {
        echo '<h2>Scheduler</h2><p>Last successful task: '.esc_html(get_option('bilvask_sub_last_run')?gmdate('c',get_option('bilvask_sub_last_run')):'not run').'. Server cron must be configured separately; no visitor-driven billing.</p>';
        $this->form('run','Run staging task once');
        if (current_user_can('manage_options')) {
            echo '<h2>Protected test configuration</h2><p>Enter dedicated test credentials here; do not send them in chat. Saved values are encrypted and never displayed. Leave key fields blank to retain existing settings. Leave the intended test mailbox blank to use the Admin notification mailbox.</p>';
            echo '<ul>';
            foreach (['api_key'=>'API key','private_key'=>'Account private key','merchant_id'=>'Merchant ID'] as $key=>$label) echo '<li>'.esc_html($label).': <strong>'.(Gateway::secret($key)?'Saved and readable':'Not configured').'</strong></li>';
            echo '</ul>';
            $this->form('connection','Check saved Quickpay connection (read only)');
            $fields='API key '.$this->input('api_key','','password').' Account private key '.$this->input('private_key','','password').' Merchant ID '.$this->input('merchant_id','','password').'<p>Intended test mailbox '.$this->input('test_email',get_option('bilvask_sub_test_email',''),'email').' Admin notification mailbox '.$this->input('admin_email',get_option('bilvask_sub_admin',get_option('admin_email')),'email').'</p><label><input type="checkbox" name="test_confirm"> I confirm dedicated test credentials and Quickpay test cards only</label><p><label><input type="checkbox" name="enable" '.checked(get_option('bilvask_sub_checkout_enabled'),true,false).'> Enable staging test checkout</label></p>';
            $this->form('settings','Save protected test settings',$fields);
        }
    }
}
