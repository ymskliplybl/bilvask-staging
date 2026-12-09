<?php
namespace Bilvask\Subscriptions;

final class Admin {
    private Engine $e;
    private string $notice='';
    private bool $failed=false;
    private string $cronUrl='';
    public function __construct(Engine $e) {
        $this->e=$e;
        add_action('admin_menu',function() {
            add_menu_page('Bilvask subscriptions','Bilvask hald','bilvask_subscriptions','bilvask-subscriptions',[$this,'screen'],'dashicons-car',28);
        });
        add_action('admin_init',function() {
            if (($_GET['page']??'')!=='bilvask-subscriptions' || ($_SERVER['REQUEST_METHOD']??'')!=='POST') return;
            if (!current_user_can('bilvask_subscriptions')) wp_die('Forbidden');
            check_admin_referer('bilvask_sub_admin');
            try { $this->handle(); if ($this->notice==='') $this->notice='Broytingin er goymd á staging.'; }
            catch (\Throwable $e) { $this->failed=true; $this->notice=$e->getMessage(); }
        });
    }
    private function form(string $action,string $label,string $fields=''): void {
        echo '<form method="post" class="bv-edit">'; wp_nonce_field('bilvask_sub_admin');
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
        if (in_array($action,['cron_enable','cron_disable'],true)) {
            if (!current_user_can('manage_options')) throw new \DomainException('Administrator required.');
            if ($action==='cron_enable') $this->cronUrl=Cron::issue();
            else update_option(Gateway::option('cron_enabled'),false,false);
            $this->e->store->audit($action,0); return;
        }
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
            $this->notice='Quickpay read-only connection successful. Saved keys are readable. Merchant mode, card authorization and signed callbacks still require acceptance testing.';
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
            if (Gateway::production() && !empty($_POST['enable']) && (!Gateway::liveEnabled() || !Gateway::terms())) throw new \DomainException('Live release enablement and approved terms are required.');
            if (!is_email($test) || !is_email($admin)) throw new \DomainException('Valid intended test and Admin recipients required.');
            $enabled=!empty($_POST['enable']);
            if ($enabled && (empty($pending['api_key']) && !Gateway::secret('api_key') || empty($pending['private_key']) && !Gateway::secret('private_key') || empty($pending['merchant_id']) && !Gateway::secret('merchant_id') || empty($_POST[Gateway::production()?'live_confirm':'test_confirm']))) throw new \DomainException('Confirm the intended merchant/card mode and all gateway fields before enabling checkout.');
            foreach ($pending as $key=>$value) Gateway::storeSecret($key,$value);
            if (Gateway::staging()) update_option('bilvask_sub_test_email',$test,false); update_option(Gateway::option('admin'),$admin,false);
            update_option(Gateway::option('checkout_enabled'),$enabled,false);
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
        $id=absint($_POST['subscription']??0); $s=$this->e->store->get($id); if ($s && $s['kind']==='subscription') Gateway::assertOwns($s);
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
            $s=$this->e->store->get($id); if ($s && $s['kind']==='subscription') Gateway::assertOwns($s);
            if ($action==='customer_details') {
                $fields=[];
                foreach (['name','surname','phone'] as $field) {
                    $fields[$field]=sanitize_text_field(wp_unslash($_POST[$field]??''));
                    if ($fields[$field]==='' || strlen($fields[$field])>200) throw new \DomainException('Navn, eftirnavn og telefon skulu útfyllast (í mesta lagi 200 tekin).');
                }
                $fields['plate']=strtoupper(preg_replace('/[^a-z0-9]/i','',wp_unslash($_POST['plate']??'')));
                if ($fields['plate']==='' || strlen($fields['plate'])>20) throw new \DomainException('Skriva eina gildiga nummarplátu (í mesta lagi 20 tekin).');
                $fields['staff_note']=sanitize_textarea_field(wp_unslash($_POST['staff_note']??''));
                if (strlen($fields['staff_note'])>4000) throw new \DomainException('Starvsfólkaviðmerkingin er ov long (í mesta lagi 4000 tekin).');
                foreach ($fields as $field=>$value) $s['data'][$field]=$value;
                $s['data']['details_staff']=get_current_user_id(); $s['data']['details_at']=time();
            } elseif ($action==='handover') {
                if ($s['data']['handover']!=='pending_customer_service' || !$s['data']['paid_through']) throw new \DomainException('No paid handover task.');
                $reference=sanitize_text_field(wp_unslash($_POST['key_reference']??''));
                if ($reference==='' || strlen($reference)>200) throw new \DomainException('Skriva eina ikki-loyniliga lykiltilvísing (í mesta lagi 200 tekin).');
                $s['data']['handover']='completed'; $s['data']['key_reference']=$reference;
                $s['data']['handover_at']=time(); $s['data']['handover_staff']=get_current_user_id();
            } elseif ($action==='key_request') {
                $next=sanitize_key($_POST['key_task']??'');
                $reason=sanitize_textarea_field(wp_unslash($_POST['key_reason']??''));
                if (!in_array($next,['disable_pending','enable_pending'],true) || $reason==='' || strlen($reason)>1000) throw new \DomainException('Vel eina lykiluppgávu og skriva orsøkina (í mesta lagi 1000 tekin).');
                if ($s['data']['handover']!=='completed') throw new \DomainException('Lykilin skal vera útflýggjaður fyrst.');
                if (in_array($s['data']['key_action'],['disable_pending','enable_pending'],true)) throw new \DomainException('Ein lykiluppgáva bíðar longu. Avgreið hana fyrst.');
                if (($next==='disable_pending' && $s['data']['key_action']==='disabled') || ($next==='enable_pending' && $s['data']['key_action']==='enabled')) throw new \DomainException('Lykilin hevur longu hesa støðu.');
                if ($next==='enable_pending' && (!in_array($s['state'],['active','cancellation_scheduled'],true) || ($s['data']['end'] && $s['data']['end']<=time()))) throw new \DomainException('Haldið skal vera virkið, áðrenn lykilin kann virkjast.');
                $s['data']['key_action']=$next; $s['data']['key_reason']=$reason;
                $s['data']['key_requested_at']=time(); $s['data']['key_requested_staff']=get_current_user_id();
            } elseif ($action==='key_done') {
                if (!in_array($s['data']['key_action'],['disable_pending','enable_pending'],true)) throw new \DomainException('No pending key action.');
                if (($_POST['expected_key_action']??'')!==$s['data']['key_action']) throw new \DomainException('Uppgávan er broytt. Dagfør síðuna og kanna hana aftur.');
                if ($s['data']['key_action']==='enable_pending' && (!in_array($s['state'],['active','cancellation_scheduled'],true) || ($s['data']['end'] && $s['data']['end']<=time()))) throw new \DomainException('Haldið er ikki virkið. Kanna haldið, áðrenn lykilin verður virkjaður.');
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
        $id=absint($_GET['subscription']??0);
        $s=$this->e->store->get($id); if ($s && $s['kind']==='subscription') Gateway::assertOwns($s);
        if (!$s || $s['kind']!=='subscription') { echo '<p role="alert">Haldið varð ikki funnið. Far aftur til yvirlitið og vel eitt hald.</p>'; return; }
        $d=$s['data']; $hidden='<input type="hidden" name="subscription" value="'.$id.'">';
        echo '<details open class="bv-sub-detail"><summary><strong>Hald #'.$id.' · '.esc_html($d['plate'].' · '.$d['product']['name']).'</strong></summary>';
        echo '<div class="bv-record-summary"><div><small>Haldsstøða</small><strong>'.esc_html(AdminWorkspace::stateLabel($s['state'])).'</strong></div><div><small>Útflýggjan</small><strong>'.esc_html(AdminWorkspace::stateLabel($d['handover'])).'</strong></div><div><small>Fysiskur lykil</small><strong>'.esc_html(AdminWorkspace::stateLabel($d['key_action'])).'</strong></div></div>';
        echo '<section class="bv-record-section"><h2>Kundaupplýsingar</h2><p>Rætta upplýsingar og goym. Telduposturin er váttaða atgongdin hjá kundanum.</p><p><strong>Teldupostur:</strong> '.esc_html($d['email']).'</p>';
        $edit=$d;
        if ($this->failed && ($_POST['bv_admin']??'')==='customer_details' && absint($_POST['subscription']??0)===$id) foreach (['name','surname','phone','plate','staff_note'] as $field) $edit[$field]=wp_unslash($_POST[$field]??'');
        $fields=$hidden.'<div class="bv-form-grid">';
        foreach (['name'=>'Fornavn','surname'=>'Eftirnavn','phone'=>'Telefon','plate'=>'Nummarpláta'] as $field=>$label) $fields.='<label>'.$label.'<input name="'.$field.'" value="'.esc_attr($edit[$field]).'" maxlength="'.($field==='plate'?20:200).'" required'.($field==='phone'?' type="tel"':'').'></label>';
        $fields.='</div><label>Viðmerking til starvsfólk<textarea name="staff_note" rows="3" maxlength="4000">'.esc_html($edit['staff_note']??'').'</textarea></label>';
        $this->form('customer_details','Goym kundaupplýsingar',$fields); echo '</section>';
        echo '<section class="bv-record-section"><h2>Lykil & kundatænasta</h2><p>Avgreið fyrst arbeiðið við fysiska lyklinum. Vátta síðani her. Hetta broytir ikki haldsstøðu ella gjøld.</p>';
        if (!empty($d['key_reference'])) echo '<p><strong>Lykiltilvísing:</strong> '.esc_html($d['key_reference']).'</p>';
        if (!empty($d['key_reason'])) echo '<p><strong>Orsøk til seinastu lykiluppgávu:</strong> '.esc_html($d['key_reason']).'</p>';
        if ($d['handover']==='pending_customer_service') $this->form('handover','Vátta útflýggjan',$hidden.'<label>Ikki-loynilig lykiltilvísing<input name="key_reference" maxlength="200" required></label>');
        if (in_array($d['key_action'],['disable_pending','enable_pending'],true)) $this->form('key_done','Vátta: '.AdminWorkspace::stateLabel($d['key_action']),$hidden.'<input type="hidden" name="expected_key_action" value="'.esc_attr($d['key_action']).'">');
        elseif ($d['handover']==='completed') {
            $options='';
            if ($d['key_action']!=='disabled') $options.='<option value="disable_pending">Óvirkja fysiskan lykil</option>';
            if ($d['key_action']!=='enabled' && in_array($s['state'],['active','cancellation_scheduled'],true) && (!$d['end'] || $d['end']>time())) $options.='<option value="enable_pending">Virkja fysiskan lykil</option>';
            $this->form('key_request','Stovna lykiluppgávu',$hidden.'<label>Uppgáva<select name="key_task" required><option value="">Vel uppgávu</option>'.$options.'</select></label><label>Orsøk<textarea name="key_reason" maxlength="1000" rows="2" required></textarea></label>');
        }
        echo '<details class="bv-secondary"><summary>Kanna seks-siffraða eyðmerkingarkotu</summary><p>Kotan er bert til eyðmerking í vaskihøllini.</p>';
        $this->form('pin_check','Kanna kotu',$hidden.'<label>Eyðmerkingarkota<input name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" required autocomplete="off"></label>'); echo '</details></section>';
        echo '<section class="bv-record-section"><h2>Avtala & gjøld</h2><dl class="bv-facts">';
        foreach (['paid_through'=>'Goldið til','next_due'=>'Næsta gjald','end'=>'Haldið endar'] as $field=>$label) echo '<div><dt>'.$label.'</dt><dd>'.esc_html($d[$field]?Rules::local($d[$field])->format('d.m.Y H:i T'):'—').'</dd></div>';
        echo '</dl>';
        if (!empty($d['review'])) echo '<p role="note"><strong>Krevur viðgerð:</strong> '.esc_html($d['review']).'</p>';
        if ($s['state']==='suspended') echo '<p>Nýggj mánaðargjøld eru steðgað. Verandi skuld verður varðveitt.</p>';
        if ($s['state']==='unverified') $this->form('resend_verify','Send váttanarteldupost aftur',$hidden);
        echo '<div class="bv-table-scroll"><table class="bv-table"><thead><tr><th>Bílegging / tíðarskeið</th><th>Við MVG</th><th>Støða</th><th>Royndir</th></tr></thead><tbody>';
        $orders=$this->e->store->list('order',$id);
        foreach ($orders as $o) echo '<tr><td>#'.(int)$o['id'].' · '.esc_html($o['data']['key']).'</td><td>'.esc_html(number_format($o['data']['amount']/100,2,',','.')).' kr.</td><td>'.esc_html(AdminWorkspace::stateLabel($o['state'])).'</td><td>'.(int)$o['data']['attempts'].'</td></tr>';
        if (!$orders) echo '<tr><td colspan="4">Eingi gjøld skrásett.</td></tr>';
        echo '</tbody></table></div><details class="bv-secondary"><summary>Uppsøgn & príshækking</summary><p>Hesar broytingar ávirka avtaluna og kunnu senda kundanum teldupost.</p>';
        if (!$d['end'] && in_array($s['state'],['active','cancellation_scheduled','payment_issue','suspended'],true)) $this->form('cancel','Skráset uppsøgn',$hidden.'<p>Haldið endar við endan av næsta kalendermánaði.</p>');
        if (in_array($s['state'],['active','cancellation_scheduled','payment_issue','suspended'],true)) $this->form('price_notice','Send fráboðan um príshækking',$hidden.'<label>Nýggjur mánaðarprísur við MVG'.$this->input('new_price','').'</label><p>Verndað fráboðan og uppsagnarfreist verða varðveitt.</p>');
        if ($s['state']==='suspended') $this->form('restart_offer','Fyrireika gjaldsuppskot',$hidden.'<label>Upphædd við MVG'.$this->input('amount','').'</label><p>Kundin skal sjálvur góðtaka. Einki gjald verður sent við at stovna uppskotið.</p>');
        echo '</details><details class="bv-secondary"><summary>Gjaldsroyndir & teldupostar</summary>';
        foreach ($this->e->store->list('attempt',$id) as $a) echo '<p>'.esc_html($a['ref'].' · '.$a['state'].' · Quickpay #'.($a['data']['provider_id']??'—')).'</p>';
        $this->form('reconcile','Kanna óavgreiddar gjaldsroyndir',$hidden.'<p>Kannar støðuna hjá gjaldsveitaranum.</p>');
        foreach ($this->e->store->list('mail',$id) as $m) echo '<p>'.esc_html($m['data']['event'].' · '.AdminWorkspace::stateLabel($m['state']).' · '.$m['data']['to']).'</p>';
        echo '</details></section></details>';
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
        if (current_user_can('manage_options')) {
            $result=get_option(Gateway::option('cron_result'),[]); $last=(int)get_option(Gateway::option('cron_last_success'),0);
            echo '<h2>Sjálvvirk koyring · Simply</h2><p>Støða: '.(get_option(Gateway::option('cron_enabled'))?'Virkjað':'Óvirkjað').'. Koyr fimta hvønn minutt í Simply cron.</p><p>Seinasta HTTP-koyring: '.esc_html($result?gmdate('c',$result['finished']).' · HTTP '.$result['status'].' · villur '.$result['errors']:'Eingin').'</p><p>Seinasta væleydnaða HTTP-koyring: '.esc_html($last?gmdate('c',$last):'Eingin').'</p>';
            if ($last && $last<time()-900) echo '<p role="alert">Eingin væleydnað koyring seinastu 15 minuttirnar. Kanna Simply cron.</p>';
            if ($this->cronUrl) echo '<label>Cron URL (loynilig, sæst bert nú)<input type="text" name="cron_url" readonly value="'.esc_attr($this->cronUrl).'" style="width:100%"></label><p>Goym hesa slóð í Simply cron. Nýggj slóð ógildar ta gomlu.</p>';
            $this->form('cron_enable','Stovna / endurnýggja cron-slóð');
            $this->form('cron_disable','Óvirkja cron-atgongd');
        }
        echo '<h2>Scheduler</h2><p>Last successful task: '.esc_html(get_option(Gateway::option('last_run'))?gmdate('c',get_option(Gateway::option('last_run'))):'not run').'. Server cron must be configured separately; no visitor-driven billing.</p>';
        $this->form('run','Run subscription task once');
        if (current_user_can('manage_options')) {
            echo '<h2>'.(Gateway::staging()?'Protected test configuration':'Protected production configuration').'</h2><p>Enter credentials for this environment here; do not send them in chat. Saved values are encrypted and never displayed. Leave key fields blank to retain existing settings. The test mailbox applies only on staging.</p>';
            echo '<ul>';
            foreach (['api_key'=>'API key','private_key'=>'Account private key','merchant_id'=>'Merchant ID'] as $key=>$label) echo '<li>'.esc_html($label).': <strong>'.(Gateway::secret($key)?'Saved and readable':'Not configured').'</strong></li>';
            echo '</ul>';
            $this->form('connection','Check saved Quickpay connection (read only)');
            $fields='API key '.$this->input('api_key','','password').' Account private key '.$this->input('private_key','','password').' Merchant ID '.$this->input('merchant_id','','password').'<p>'.(Gateway::staging()?'Intended test mailbox '.$this->input('test_email',get_option('bilvask_sub_test_email',''),'email').' ':'').'Admin notification mailbox '.$this->input('admin_email',get_option(Gateway::option('admin'),Gateway::production()?'info@bilvask.fo':get_option('admin_email')),'email').'</p><label><input type="checkbox" name="'.(Gateway::staging()?'test_confirm':'live_confirm').'"> '.(Gateway::staging()?'I confirm Quickpay test mode and test cards only':'I confirm the intended live merchant and release configuration').'</label><p><label><input type="checkbox" name="enable" '.checked(Gateway::checkoutEnabled(),true,false).'> '.(Gateway::staging()?'Enable staging test checkout':'Enable production checkout (release gate required)').'</label></p>';
            $this->form('settings','Save protected gateway settings',$fields);
        }
    }
}
