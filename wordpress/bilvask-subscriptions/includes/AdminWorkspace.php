<?php
namespace Bilvask\Subscriptions;

/** Operational views over the canonical engine; no alternate payment state machine. */
final class AdminWorkspace {
    private Engine $e;
    private Admin $admin;
    private array $subs=[];
    public function __construct(Engine $e,Admin $admin) { $this->e=$e; $this->admin=$admin; }
    public static function records(Store $store,string $kind): array {
        $all=[]; $after=0;
        do { $batch=$store->page($kind,$after,250); foreach ($batch as $r) { $all[]=$r; $after=$r['id']; } } while (count($batch)===250);
        return array_reverse($all);
    }
    public static function observeEnquiries(Engine $e): void {
        // Observe the existing synchronous contact mail. Never replace/retry/suppress it.
        $record=function(array $mail,string $delivery) use($e) {
            if (Engine::$sendingPrivateMail || ContactMailTemplates::kind($mail['subject']??'',$mail['headers']??[])!=='admin') return;
            $body=(string)($mail['message']??'');
            $ref=wp_generate_uuid4();
            $text=html_entity_decode(strip_tags(preg_replace('~</(?:p|div|tr|h[1-6])>|<br\s*/?>~i',"\n",$body)),ENT_QUOTES,'UTF-8');
            $e->store->create('enquiry',$ref,'new',['subject'=>$mail['subject'],'body'=>$text,'delivery'=>$delivery,'at'=>time(),'note'=>'']);
        };
        // Logging must never turn successful contact delivery into a failed form response.
        add_action('wp_mail_succeeded',function($mail) use($record) { try { $record($mail,'transport_accepted'); } catch (\Throwable $ignored) { error_log('Bilvask enquiry history could not be recorded; contact delivery unchanged.'); } });
        add_action('wp_mail_failed',function($error) use($record) { try { $data=$error->get_error_data(); if (is_array($data)) $record($data,'failed'); } catch (\Throwable $ignored) { error_log('Bilvask enquiry history could not be recorded; contact delivery unchanged.'); } });
    }
    private function url(string $view,array $args=[]): string { return admin_url('admin.php?'.http_build_query(array_merge(['page'=>'bilvask-subscriptions','view'=>$view],$args))); }
    private function link(int $id): string { return '<a href="'.esc_url($this->url('subscriptions',['subscription'=>$id])).'">#'.$id.'</a>'; }
    private function manage(int $id): string { return '<a class="button" href="'.esc_url($this->url('subscriptions',['subscription'=>$id])).'">Umsit hald #'.$id.'</a>'; }
    private function date(int $ts): string { return $ts?Rules::local($ts)->format('d.m.Y H:i'):'—'; }
    private function money(int $amount): string { return number_format($amount/100,2,',','.').' kr.'; }
    public static function stateLabel(string $state): string {
        $labels=['active'=>'Virkið','verified'=>'Teldupostur váttaður','unverified'=>'Óváttað','pending_auth'=>'Bíðar eftir korti','payment_issue'=>'Gjaldstrupulleiki','suspended'=>'Steðgað','ended'=>'Endað','cancellation_scheduled'=>'Uppsagt','pending_customer_service'=>'Bíðar eftir kundatænastu','not_due'=>'Ikki klárt','completed'=>'Avgreitt','new'=>'Nýtt','in_progress'=>'Í viðgerð','transport_accepted'=>'Móttikið av postveitara','failed'=>'Miseydnað','sending'=>'Sendir','paid'=>'Goldið','unpaid'=>'Ógoldið','none'=>'Eingin skrásett lykilbroyting','enabled'=>'Lykil virkin','disabled'=>'Lykil óvirkin','enable_pending'=>'Virkja lykil','disable_pending'=>'Óvirkja lykil'];
        return $labels[$state]??$state;
    }
    private function badge(string $state): string {
        return '<span class="bv-badge bv-'.esc_attr($state).'">'.esc_html(self::stateLabel($state)).'</span>';
    }
    private function table(array $heads,array $rows): void {
        echo '<div class="bv-table-scroll"><table class="bv-table"><thead><tr>';
        foreach ($heads as $h) echo '<th scope="col">'.esc_html($h).'</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) { echo '<tr>'; foreach ($row as $i=>$cell) echo '<td data-label="'.esc_attr($heads[$i]).'">'.$cell.'</td>'; echo '</tr>'; }
        if (!$rows) echo '<tr><td colspan="'.count($heads).'" class="bv-empty">Eingi úrslit. Royn at broyta leitina ella sígg øll.</td></tr>';
        echo '</tbody></table></div>';
    }
    private function form(string $action,string $label,string $fields): void {
        echo '<form method="post" class="bv-edit">'; wp_nonce_field('bilvask_sub_admin');
        echo '<input type="hidden" name="bv_admin" value="'.esc_attr($action).'">'.$fields.'<button class="button button-primary">'.esc_html($label).'</button></form>';
    }
    private function filtered(array $records,callable $search): array {
        $q=strtolower(trim(sanitize_text_field(wp_unslash($_GET['q']??'')))); $status=sanitize_key($_GET['status']??'');
        return array_values(array_filter($records,fn($r)=>(!$q || str_contains(strtolower($search($r)),$q)) && (!$status || $status===$r['state'])));
    }
    private function filters(string $view,array $records,string $placeholder): void {
        $states=array_unique(array_column($records,'state')); sort($states);
        echo '<form class="bv-filters" method="get"><input type="hidden" name="page" value="bilvask-subscriptions"><input type="hidden" name="view" value="'.esc_attr($view).'"><label>Leita<input name="q" placeholder="'.esc_attr($placeholder).'" value="'.esc_attr($_GET['q']??'').'"></label><label>Støða<select name="status"><option value="">Allar støður</option>';
        foreach ($states as $state) echo '<option value="'.esc_attr($state).'" '.selected($_GET['status']??'',$state,false).'>'.esc_html(self::stateLabel($state)).'</option>';
        echo '</select></label>';
        if ($view==='mail') { echo '<label>Slag<select name="source">'; foreach ([''=>'Allir teldupostar','subscription'=>'Mánaðarhald','contact'=>'Kontaktfyrispurningar'] as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected($_GET['source']??'',$key,false).'>'.esc_html($label).'</option>'; echo '</select></label>'; }
        echo '<button class="button">Leita</button><a href="'.esc_url($this->url($view)).'">Nullstilla</a></form>';
    }
    private function slice(array $records,string $view): array {
        $total=count($records); $pages=max(1,(int)ceil($total/25)); $page=min($pages,max(1,absint($_GET['pagenum']??1)));
        echo '<div class="bv-pagination"><span>'.$total.' úrslit · Síða '.$page.' av '.$pages.'</span>';
        foreach ([$page-1=>'← Fyrra',$page+1=>'Næsta →'] as $n=>$label) if ($n>=1 && $n<=$pages) echo '<a class="button" href="'.esc_url($this->url($view,['q'=>sanitize_text_field($_GET['q']??''),'status'=>sanitize_key($_GET['status']??''),'pagenum'=>$n,'source'=>sanitize_key($_GET['source']??'')])).'">'.esc_html($label).'</a>';
        echo '</div>'; return array_slice($records,($page-1)*25,25);
    }
    public function screen(string $notice): void {
        foreach (self::records($this->e->store,'subscription') as $s) $this->subs[$s['id']]=$s;
        $views=['overview'=>'Yvirlit','subscriptions'=>'Hald & kundar','service'=>'Kundatænasta','orders'=>'Bíleggingar & gjøld','products'=>'Vørur & avsláttur','templates'=>'Teldupostboð & rás','mail'=>'Teldupostloggur','enquiries'=>'Fyrispurningar','activity'=>'Søgulisti','settings'=>'Uppseting'];
        $view=sanitize_key($_GET['view']??'overview'); if (!isset($views[$view])) $view='overview';
        echo '<link rel="stylesheet" href="'.esc_url(plugins_url('../assets/admin.css',__FILE__)).'?ver=0.2.15"><div class="bv-workspace"><aside class="bv-sidebar"><div class="bv-brand">BilVask<span>.fo</span><small>UMSITING</small></div><nav aria-label="Bilvask umsiting">';
        foreach ($views as $key=>$label) echo '<a '.($view===$key?'aria-current="page"':'').' href="'.esc_url($this->url($key)).'">'.esc_html($label).'</a>';
        echo '</nav><p>WordPress · Admin / Editor</p></aside><main class="bv-main"><header class="bv-heading"><div><span class="bv-eyebrow">YVIRLIT & UMSITING</span><h1>'.esc_html($views[$view]).'</h1></div><a class="button" href="'.esc_url(home_url('/?bilvask-hald=1')).'" target="_blank" rel="noopener">Sí kundarás ↗</a></header>'.(Gateway::staging()?'<div class="bv-test">STAGING · QUICKPAY TEST — Verulig atgongd til vaskihøllina verður ikki stovnað.</div>':'').'';
        if ($notice) echo '<div role="status" class="bv-feedback">'.esc_html($notice).'</div>';
        if ($view==='overview') $this->overview();
        elseif ($view==='subscriptions') $this->subscriptions();
        elseif ($view==='service') $this->service();
        elseif ($view==='orders') $this->orders();
        elseif ($view==='products') { echo '<section class="bv-card">'; $this->admin->products(); echo '</section>'; }
        elseif ($view==='settings') { echo '<section class="bv-card">'; $this->admin->settings(); echo '</section>'; }
        elseif ($view==='templates') $this->templates();
        elseif ($view==='mail') $this->mail();
        elseif ($view==='enquiries') $this->enquiries();
        elseif ($view==='activity') $this->activity();
        echo '</main></div>';
    }
    private function overview(): void {
        $active=0;$issues=0;$service=0;
        foreach ($this->subs as $s) { if (in_array($s['state'],['active','cancellation_scheduled'],true)) $active++; if (in_array($s['state'],['payment_issue','suspended'],true) || !empty($s['data']['review'])) $issues++; if ($s['data']['handover']==='pending_customer_service' || in_array($s['data']['key_action'],['disable_pending','enable_pending'],true)) $service++; }
        echo '<div class="bv-stats">';
        foreach ([['Hald tilsamans',count($this->subs),'subscriptions'],['Virkin hald',$active,'subscriptions'],['Krevur viðgerð',$issues,'subscriptions'],['Lyklar at avgreiða',$service,'service']] as [$label,$n,$to]) echo '<a href="'.esc_url($this->url($to)).'"><span>'.esc_html($label).'</span><strong>'.$n.'</strong><small>Sí yvirlit →</small></a>';
        echo '</div><section class="bv-card"><h2>Nýggjastu hald</h2>';
        $rows=[]; foreach (array_slice($this->subs,0,8,true) as $s) $rows[]=[$this->link($s['id']),esc_html($s['data']['name'].' '.$s['data']['surname']),esc_html($s['data']['plate']),esc_html($s['data']['product']['name']),$this->badge($s['state']),$this->badge($s['data']['handover'])];
        $this->table(['Hald','Kundi','Nummarpláta','Pakki','Støða','Kundatænasta'],$rows); echo '</section><section class="bv-card"><h2>Daglig viðgerð</h2><p>Gjøld, rættur til vask og fysiskur lykil eru hvør sítt. Ein goldin bílegging kann bíða eftir lyklaútflýggjan.</p><p>Prísir eru við 25% MVG. Verndaðar príshækkingar og uppsagnarfreistir verða varðveittar.</p></section>';
    }
    private function subscriptions(): void {
        if (!empty($_GET['subscription'])) { echo '<section class="bv-card"><a href="'.esc_url($this->url('subscriptions')).'">← Øll hald</a>'; $this->admin->subscriptions(); echo '</section>'; return; }
        $all=array_values($this->subs); echo '<section class="bv-card bv-record-list">'; $this->filters('subscriptions',$all,'Navn, teldupostur, nummarpláta ella tilvísing');
        $all=$this->filtered($all,fn($s)=>$s['ref'].' '.implode(' ',[$s['data']['name'],$s['data']['surname'],$s['data']['plate'],$s['data']['email']]));
        $rows=[]; foreach ($this->slice($all,'subscriptions') as $s) { $d=$s['data']; $rows[]=[$this->link($s['id']).'<small>'.esc_html($s['ref']).'</small>','<strong>'.esc_html($d['name'].' '.$d['surname']).'</strong><small>'.esc_html($d['email']).'</small>',esc_html($d['plate']),esc_html($d['product']['name']),$this->badge($s['state']),esc_html($this->date((int)$d['paid_through'])),esc_html($this->date((int)$d['next_due'])),$this->badge($d['handover']),$this->manage($s['id'])]; }
        $this->table(['Hald','Kundi','Bilur','Pakki','Støða','Goldið til','Næsta gjald','Kundatænasta','Viðgerð'],$rows); echo '</section>';
    }
    private function service(): void {
        echo '<section class="bv-card bv-record-list"><h2>Lyklar & undantøk</h2><p>Avgreið lykilin manuelt og skráset arbeiðið á haldinum. Hetta broytir ikki gjaldsstøðuna.</p>';
        $rows=[]; foreach ($this->subs as $s) {
            $d=$s['data']; if ($d['handover']!=='pending_customer_service' && !in_array($d['key_action'],['disable_pending','enable_pending'],true) && empty($d['review'])) continue;
            $tasks=[]; $hidden='<input type="hidden" name="subscription" value="'.$s['id'].'">';
            ob_start();
            if ($d['handover']==='pending_customer_service') {
                $tasks[]='Útflýggja lykil og vegleið kundan';
                $this->form('handover','Vátta útflýggjan',$hidden.'<label>Ikki-loynilig lykiltilvísing<input name="key_reference" maxlength="200" required></label>');
            }
            if (in_array($d['key_action'],['disable_pending','enable_pending'],true)) {
                $label=$d['key_action']==='disable_pending'?'Óvirkja fysiskan lykil':'Virkja fysiskan lykil'; $tasks[]=$label;
                $this->form('key_done','Vátta: '.$label,$hidden.'<input type="hidden" name="expected_key_action" value="'.esc_attr($d['key_action']).'">');
            }
            if (!empty($d['review'])) $tasks[]='Krevur viðgerð: '.$d['review'];
            $actions=ob_get_clean().$this->manage($s['id']);
            if (!empty($d['key_reason'])) $tasks[]=$d['key_reason'];
            $rows[]=[$this->link($s['id']),esc_html($d['name'].' '.$d['surname'].' · '.$d['plate']),esc_html($d['phone']),$this->badge($s['state']),$this->badge($d['handover']),esc_html(implode(' · ',$tasks)),$actions];
        }
        $this->table(['Hald','Kundi / bilur','Telefon','Haldsstøða','Útflýggjan','Uppgáva','Viðgerð'],$rows); echo '</section>';
    }
    private function orders(): void {
        $orders=self::records($this->e->store,'order');
        echo '<section class="bv-card"><p>'.(Gateway::staging()?'QUICKPAY TEST · ':'').'Støðan kemur frá gjaldsváttan og avstemming. Eingin knappur merkir eitt óváttað gjald sum goldið.</p>';
        $this->filters('orders',$orders,'Navn, nummarpláta, bílegging ella tilvísing');
        $orders=$this->filtered($orders,function($o) { $s=$this->subs[$o['owner']]['data']??[]; return $o['id'].' '.$o['ref'].' '.implode(' ',[$s['name']??'',$s['surname']??'',$s['plate']??'',$s['email']??'']); });
        $rows=[]; foreach ($this->slice($orders,'orders') as $o) { $s=$this->subs[$o['owner']]['data']??[]; $d=$o['data']; $rows[]=['<strong>#'.$o['id'].'</strong><small>'.esc_html($d['key']??'').'</small>',$this->link($o['owner']).' '.esc_html($s['plate']??''),esc_html($this->money($d['amount'])),esc_html($this->money($d['vat']??0)),$this->badge($o['state']),esc_html((string)($d['attempts']??0)),'<details><summary>Gjaldsroyndir</summary>'.$this->attempts($o).'</details>']; }
        $this->table(['Bílegging / tíð','Hald / bilur','Við MVG','MVG','Støða','Royndir','Tilvísingar'],$rows); echo '</section>';
    }
    private function attempts(array $order): string {
        $html=''; foreach ($this->e->store->list('attempt',$order['owner']) as $a) if (($a['data']['order']??0)===$order['id']) $html.='<p>'.esc_html($a['ref'].' · '.$a['state'].' · Quickpay #'.($a['data']['provider_id']??'—')).'</p>';
        return $html?:'<p>Eingin gjaldsroynd skrásett.</p>';
    }
    private function mail(): void {
        $all=ContactMailLog::merge(self::records($this->e->store,'mail'),ContactMailLog::records()); echo '<section class="bv-card"><p>Móttikið av postveitara er ikki váttan fyri levering í innbakka. Tryggar innritanarslóðir verða fjaldar.</p>';
        $this->filters('mail',$all,'Móttakari, evni ella slag');
        $source=sanitize_key($_GET['source']??'');
        if (in_array($source,['contact','subscription'],true)) $all=array_values(array_filter($all,fn($m)=>$m['data']['source']===$source));
        $all=$this->filtered($all,fn($m)=>implode(' ',[$m['data']['to']??'',$m['data']['subject']??'',$m['data']['event']??'']));
        foreach ($this->slice($all,'mail') as $m) { $d=$m['data']; echo '<article class="bv-mail"><div><h3>'.esc_html($d['subject']??$d['event']??'Teldupostur').'</h3><small>'.esc_html(($d['to']??'—').' · '.($d['event']??'—')).' · '.($d['source']==='contact'?'WP Mail Logging #'.(int)$m['id']:$this->link($m['owner'])).'</small></div><span>'.esc_html($this->date((int)($d['at']??0))).'</span>'.$this->badge($m['state']).'<details><summary>Sí innihald</summary><pre>'.esc_html($d['body']??'Innihaldið varð ikki goymt í eldru útgávuni.').'</pre></details></article>'; }
        echo '</section>';
    }
    private function templates(): void {
        echo '<section class="bv-card"><h2>Teldupostrásin</h2><p>Tekning → vátta teldupost → Quickpay → váttað capture → virkið hald + gjaldsváttan → Admin fær lyklaumbøn.</p><p>Endurnýggjan → gjaldsváttan. Miseydnað gjald → fráboðan → loyvdar endurroyndir +24/+48 tímar → steðgur +72 tímar. Uppsøgn og príshækking hava egnar fráboðanir.</p><p>Váttanir, gjaldupplýsingar og tryggar slóðir eru altíð við. Plásshaldarar: {{subject}}, {{message}}, {{customer}}, {{plate}}, {{product}}. Broyt orðing sum vanligan tekst. Telduposturin verður sendur við felags sniði og týðiligum knappum. {{message}} varðveitir gjaldupplýsingar, freistir og tryggar slóðir. Eingin teldupostur verður sendur við at goyma ein frymil.</p></section>';
        foreach (MailTemplates::catalogue() as $key=>[$label,$audience,$trigger]) { $t=MailTemplates::get($key); echo '<section class="bv-card"><details><summary><strong>'.esc_html($label).'</strong> · '.esc_html($audience).'</summary><p>'.esc_html($trigger).'</p>';
            $fields='<input type="hidden" name="template" value="'.esc_attr($key).'"><label>Evni<input name="subject" maxlength="200" value="'.esc_attr($t['subject']).'" required></label><label>Innihald<textarea name="body" rows="7" required>'.esc_html($t['body']).'</textarea></label>';
            $this->form('template','Goym teldupostfrymil',$fields);
            $preview=MailTemplates::render($key,'Dømi um teldupost','[Váttaðar upplýsingar, upphædd, freist og trygg slóð frá skipanini]',['name'=>'Anna','surname'=>'Dømi','plate'=>'AB123','product'=>['name'=>'Gull']]);
            echo '<details><summary>Forskoðan av goymdum frymli · dømi</summary><iframe title="Teldupostforskoðan" sandbox="" style="width:100%;height:650px;border:1px solid #d5e0d0" srcdoc="'.esc_attr(MailTemplates::html($key,$preview['subject'],$preview['body'])).'"></iframe><h3>Tekstútgáva</h3><pre>'.esc_html($preview['body']).'</pre></details></details></section>';
        }
        echo '<section class="bv-card"><h2>Kontaktfrymlar</h2><p>Broyt orðing og evni. Móttakarar, Reply-To, sendirás og dynamiskar upplýsingar verða varðveitt. Goymsla sendir ongan teldupost.</p></section>';
        foreach (['customer'=>'Kontaktváttan til kundan','admin'=>'Kontaktfráboðan til Admin'] as $key=>$label) {
            $t=ContactMailTemplates::get($key);
            echo '<section class="bv-card"><details><summary><strong>'.esc_html($label).'</strong></summary>';
            $fields='<input type="hidden" name="template" value="'.$key.'">';
            foreach (['subject'=>'Evni','title'=>'Yvirskrift','intro'=>'Inngangur','closing'=>'Endi'] as $field=>$name) {
                $fields.='<label>'.$name.(in_array($field,['intro','closing'],true)?'<textarea name="'.$field.'" rows="4" required>'.esc_html($t[$field]).'</textarea>':'<input name="'.$field.'" maxlength="200" value="'.esc_attr($t[$field]).'" required>').'</label>';
            }
            $this->form('contact_template','Goym kontaktfrymil',$fields);
            echo '<details><summary>Forskoðan av goymdum frymli · dømi</summary><h3>'.esc_html($t['subject']).'</h3><pre>'.esc_html($t['title']."\n\n".$t['intro']."\n\n".($key==='admin'?'[Navn, teldupostur, telefon, tænasta, bilslag, ynsktur dagur, pakki og viðmerking frá fyrispurninginum]':'[Ynsktur dagur og óváttað bíleggingarstøða frá fyrispurninginum]')."\n\n".$t['closing']).'</pre></details></details></section>';
        }
    }
    private function enquiries(): void {
        $all=self::records($this->e->store,'enquiry'); echo '<section class="bv-card"><p>Kontaktfyrispurningar verða skrásettar frá hesi útgávuni, tá verandi kontakt-plugin sendir Admin-boð. Eldri fyrispurningar verða ikki innfluttar. Hetta er ikki ein bíleggingarváttan.</p>';
        $this->filters('enquiries',$all,'Navn, teldupostur ella innihald');
        $all=$this->filtered($all,fn($r)=>$r['data']['body'].' '.($r['data']['note']??''));
        foreach ($this->slice($all,'enquiries') as $r) { $d=$r['data']; echo '<article class="bv-enquiry"><h3>#'.$r['id'].' '.esc_html($d['subject']??$d['event']??'Teldupostur').'</h3><p>'.esc_html($this->date((int)($d['at']??0))).' '.$this->badge($r['state']).' '.$this->badge($d['delivery']).'</p><pre>'.esc_html($d['body']).'</pre>';
            $fields='<input type="hidden" name="enquiry" value="'.$r['id'].'"><label>Støða<select name="state">'; foreach (['new'=>'Nýtt','in_progress'=>'Í viðgerð','completed'=>'Avgreitt'] as $key=>$label) $fields.='<option value="'.$key.'" '.selected($r['state'],$key,false).'>'.$label.'</option>';
            $fields.='</select></label><label>Innanhýsis viðmerking<textarea name="note" rows="3">'.esc_html($d['note']??'').'</textarea></label>'; $this->form('enquiry','Goym viðgerð',$fields); echo '</article>';
        } echo '</section>';
    }
    private function activity(): void {
        $all=self::records($this->e->store,'event'); echo '<section class="bv-card">'; $this->filters('activity',$all,'Hending ella tilvísing');
        $all=$this->filtered($all,fn($r)=>$r['data']['event'].' '.$r['owner']); $rows=[];
        foreach ($this->slice($all,'activity') as $r) { $d=$r['data']; $rows[]=[esc_html($this->date((int)($d['at']??0))),esc_html($d['event']),$r['owner']?$this->link($r['owner']):'—',esc_html((string)$d['staff']),'<pre>'.esc_html(wp_json_encode($d['details']??[])).'</pre>']; }
        $this->table(['Tíð','Hending','Tilvísing','Starvsfólk ID','Upplýsingar'],$rows); echo '</section>';
    }
}
