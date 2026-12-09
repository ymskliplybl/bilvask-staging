<?php
namespace Bilvask\Subscriptions;

final class Front {
    private Engine $e;
    private string $notice='';
    private bool $signupSent=false;
    private bool $linkRequested=false;
    public function __construct(Engine $engine) {
        $this->e=$engine;
        add_action('template_redirect',[$this,'route'],-100);
        add_shortcode('bilvask_subscriptions',[$this,'render']);
    }
    private function field(string $name,string $label,string $type='text',string $value=''): string {
        return '<label>'.esc_html($label).'<input name="'.esc_attr($name).'" type="'.esc_attr($type).'" value="'.esc_attr($value).'" required maxlength="100"></label>';
    }
    private function csrf(): string {
        return hash_hmac('sha256',($_COOKIE['bvsub_csrf']??'').':'.($_COOKIE['bvsub_session']??''),wp_salt('nonce'));
    }
    public function form(string $action,string $label,string $extra=''): string {
        return '<form method="post"><input type="hidden" name="bv_action" value="'.esc_attr($action).'"><input type="hidden" name="bv_csrf" value="'.esc_attr($this->csrf()).'">'.$extra.'<button type="submit" class="button">'.esc_html($label).'</button></form>';
    }
    public function route(): void {
        if (!isset($_GET['bilvask-hald'])) return;
        nocache_headers(); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex, nofollow');
        if (empty($_COOKIE['bvsub_csrf'])) {
            $csrf=bin2hex(random_bytes(32));
            setcookie('bvsub_csrf',$csrf,['expires'=>time()+3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']); $_COOKIE['bvsub_csrf']=$csrf;
        }
        if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
            try {
                if (!hash_equals($this->csrf(),(string)($_POST['bv_csrf']??''))) throw new \RuntimeException('Endurles síðuna og royn aftur.');
                $this->handle();
            } catch (\Throwable $e) { $this->notice=$e->getMessage(); }
        }
        status_header(200);
        echo '<!doctype html><html lang="fo"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Mánaðarhald · Bilvask.fo</title>';
        // Private token pages must not run third-party analytics injected by wp_head/footer.
        echo '<link rel="stylesheet" href="'.esc_url(plugins_url('../assets/subscriptions.css',__FILE__)).'?ver=0.2.13"></head><body class="bilvask-sub-page"><header class="bv-sub-header"><a href="https://bilvask.fo/">BilVask.fo</a><span>'.(Gateway::staging()?'STAGING · QUICKPAY TEST':'Mánaðarhald').'</span></header><main>'.$this->render().'</main><script src="'.esc_url(plugins_url('../assets/payment-status.js',__FILE__)).'?ver=0.2.13" defer></script></body></html>'; exit;
    }
    private function handle(): void {
        if (!Gateway::supported()) throw new \RuntimeException('Staging only.');
        $action=sanitize_key($_POST['bv_action']??'');
        if ($action==='signup') {
            $this->e->signup(wp_unslash($_POST)); $this->signupSent=true; $this->notice=''; return;
        }
        if ($action==='renew_link') {
            $this->e->renewLink((string)($_POST['link_token']??''),sanitize_key($_POST['link_purpose']??''));
            $this->linkRequested=true; $this->notice=''; return;
        }
        if (in_array($action,['verify','access'],true)) {
            $id=$this->e->consume((string)($_POST['link_token']??''),$action);
            if ($action==='verify') $this->e->store->locked('sub:'.$id,function() use($id) {
                $s=$this->e->store->get($id); if ($s['state']==='unverified') { $s['state']='verified'; $s['data']['verified_at']=time(); $this->e->store->save($s); }
            });
            $this->e->session($id);
            wp_safe_redirect(home_url('/?bilvask-hald=1')); exit;
        }
        if ($action==='request_access') {
            $email=sanitize_email(wp_unslash($_POST['email']??''));
            $this->e->rate('access:'.($_SERVER['REMOTE_ADDR']??'').':'.$email);
            if (Gateway::recipientAllowed($email)) {
                foreach ($this->e->store->list('subscription') as $s) if (strtolower($s['data']['email'])===strtolower($email) && Gateway::owns($s)) {
                    $purpose=$s['state']==='unverified'?'verify':'access';
                    $link=home_url('/?bilvask-hald=1&'.$purpose.'='.$this->e->token($s['id'],$purpose));
                    $this->e->email($s['id'],'access:'.bin2hex(random_bytes(8)),'Umsit títt hald',"Halt fram við tryggu slóðini:\n$link");
                }
            }
            $this->notice='Um telduposturin er skrásettur, fært tú eina trygga slóð.'; return;
        }
        $s=$this->e->current(); if (!$s) throw new \RuntimeException('Bið um eina nýggja trygga slóð.');
        $this->e->rate('actions:'.$s['id'],40);
        switch ($action) {
            case 'cancel':
                if (empty($s['data']['paid_through'])) throw new \DomainException('Haldið er ikki virkið enn. Einki virkið hald er at siga upp.');
                $this->e->cancel($s['id']); $this->notice='Uppsøgnin er móttikin. Kanna tín teldupost.'; break;
            case 'requote': $this->e->requote($s['id']); $this->notice='Prísdømið er dagført. Kanna upphædd og dagfestingar áðrenn tú heldur fram.'; break;
            case 'checkout':
                if (empty($_POST['accept_quote'])) throw new \DomainException('Vátta upphædd, dagfestingar og treytir.');
                if (!Gateway::checkoutEnabled()) throw new \RuntimeException('Gjald er ikki sett upp enn.');
                $url=$this->e->authorize($s['id']); wp_redirect($url,303); exit;
            case 'card':
                if (empty($s['data']['paid_through'])) throw new \DomainException('Gjaldið fyrsta gjaldið við gjaldsknappinum fyri at virkja haldið.');
                if (!Gateway::checkoutEnabled()) throw new \RuntimeException('Gjald er ikki sett upp enn.');
                $url=$this->e->authorize($s['id'],true); wp_redirect($url,303); exit;
            case 'recover':
                if (!Gateway::checkoutEnabled()) throw new \RuntimeException('Gjald er ikki sett upp enn.');
                $this->e->store->locked('sub:'.$s['id'],function() use($s) {
                    $s=$this->e->store->get($s['id']);
                    if (empty($s['data']['authorized']) || ($s['data']['end'] && $s['data']['end']<=time())) throw new \DomainException('Gjaldsheimild ella haldstíð skal kannast.');
                    foreach ($this->e->store->list('order',$s['id']) as $o) if (!$waiting && $o['state']!=='paid' && $o['data']['end']>time()) {
                        if (empty($_POST['confirm_amount']) || (int)$_POST['confirm_amount']!==$o['data']['amount']) throw new \DomainException('Vátta upphæddina fyri at gjalda.');
                        $this->e->charge($s,$o); return;
                    }
                    throw new \DomainException('Einki núverandi útistandandi gjald. Eldri skuld verður avgreidd av kundatænastuni.');
                });
                $this->notice='Gjaldsroyndin er skrásett. Virkið hald verður bert váttað eftir móttikið gjald.'; break;
            case 'restart':
                if (!Gateway::checkoutEnabled() || empty($_POST['accept_restart'])) throw new \DomainException('Vátta gjaldið fyri at halda fram.');
                $this->e->acceptRestart($s['id']); $this->notice='Uppskotið er góðkent. Bíða eftir gjaldsváttan.'; break;
            case 'reset_pin':
                $this->e->changePin($s['id'],(string)($_POST['new_pin']??''));
                $this->notice='Eyðmerkingarkotan er dagførd. Kanna teldupostin við kotuni.'; break;
        }
    }
    private function paymentResult(array $s): string {
        $d=$s['data'];
        $cardId=absint($_GET['card_return']??0);
        if ($cardId) {
            $updated=!empty($d['authorized']) && (int)($d['gateway_id']??0)===$cardId && empty($d['replacement_intent']);
            $pending=(int)($d['replacement_id']??0)===$cardId && !empty($d['replacement_intent']);
            $state=$updated?'card_updated':($pending?'pending':'review');
            $title=$updated?'Gjaldskortið er dagført':($pending?'Vit vátta gjaldskortið':'Kundatænastan kannar gjaldskortið');
            $message=$updated?'Nýggja gjaldsheimildin er váttað. Hetta er ikki ein nýggj gjaldsváttan.':($pending?'Bíða eina løtu. Støðan verður dagførd sjálvvirkandi. Dagfør ikki kortið av nýggjum, meðan vit bíða.':'Send ikki eina nýggja umbøn. Set teg í samband við kundatænastuna.');
            return '<div id="bv-payment-result" data-subscription="'.(int)$s['id'].'" data-payment-result="'.esc_attr($state).'" class="bv-result" role="status" aria-live="polite"><h2>'.esc_html($title).'</h2><p>'.esc_html($message).'</p><p><a href="'.esc_url(home_url('/?bilvask-hald=1&payment=return&card_return='.$cardId)).'">Dagfør støðuna</a></p></div>';
        }
        $state='pending';
        $message='Vit bíða eftir gjaldsváttan frá Quickpay. Støðan verður dagførd sjálvvirkandi. Byrja ikki gjaldið av nýggjum, meðan vit kanna støðuna.';
        if (in_array($s['state'],['active','cancellation_scheduled'],true) && $d['paid_through']>time()) {
            $state='paid'; $message='Gjaldið er móttikið og títt vaskihald er virkið. Tú skalt ikki gjalda aftur.';
        } elseif (!empty($d['review']) || $s['state']==='ended') {
            $state='review'; $message='Kundatænastan skal kanna gjaldið og haldið. Send ikki gjaldið aftur.';
        } else {
            $pending=false; $failed=false;
            foreach ($this->e->store->list('attempt',$s['id']) as $attempt) {
                if (in_array($attempt['state'],['sending','uncertain','pending','authorized'],true)) $pending=true;
                if ($attempt['state']==='failed') $failed=true;
            }
            if (!$pending && $failed) {
                $state='failed'; $message='Gjaldið eydnaðist ikki. Haldið er ikki virkið. Kanna fráboðanina í teldupostinum ella set teg í samband við kundatænastuna.';
            } elseif (!$pending && empty($d['paid_through']) && $d['quote']['expires']<=time()) {
                $state='quote_expired'; $message='Prísdømið er útgingið. Dagfør prísdømið niðanfyri og góðkenn tað, áðrenn tú heldur fram. Eingin nýggj gjaldsroynd verður gjørd við at kanna støðuna.';
            }
        }
        return '<div id="bv-payment-result" data-subscription="'.(int)$s['id'].'" data-payment-result="'.esc_attr($state).'" class="bv-result" role="status" aria-live="polite"><h2>'.($state==='paid'?'Títt vaskihald er virkið':'Gjaldsstøða').'</h2><p>'.esc_html($message).'</p><p><a href="'.esc_url(home_url('/?bilvask-hald=1&payment=return')).'">Dagfør gjaldsstøðuna</a></p></div>';
    }
    public function render(): string {
        if (!Gateway::supported()) return '';
        ob_start(); ?>
        <section class="bv-sub"><p class="eyebrow">MÁNAÐARHALD<?php if (Gateway::staging()) echo ' · TEST'; ?></p><h1>Títt vaskihald</h1>
        <?php if (Gateway::staging()) echo '<p class="bv-test-note">Hetta er ein staging-test. Eingin verulig bílegging ella atgongd til vaskihøllina verður stovnað.</p>'; ?>
        <p><a href="<?php echo esc_url(home_url('/solutreytir/')); ?>" target="_blank" rel="noopener noreferrer">Sølutreytir <span aria-label="letur upp í nýggjum vindeyga">↗</span></a></p>
        <?php if ($this->notice) echo '<p class="bv-notice" role="status">'.esc_html($this->notice).'</p>';
        if ($this->signupSent) {
            echo '<div class="bv-result" role="status"><h2>Kanna tín teldupost</h2><p>Vit hava sent tær eina váttanarslóð. Opna teldupostin og trýst á slóðina fyri at halda fram til gjald.</p><p><strong>Tekningin er ikki liðug enn. Einki gjald er tikið, og haldið er ikki virkið.</strong></p><p>Kanna eisini óynsktan teldupost. Hevur tú tørv á hjálp, ring +298 716060.</p></div></section>';
            return ob_get_clean();
        }
        if ($this->linkRequested) {
            echo '<div class="bv-result" role="status"><h2>Kanna tín teldupost</h2><p>Um slóðin hoyrir til eitt skrásett hald, senda vit eina nýggja slóð til teldupostin, sum varð nýttur við tekningina. Kanna eisini óynsktan teldupost.</p><p>Opna nýggju slóðina í tí kaga, har tú vilt halda fram. Hon kann nýtast eina ferð. Einki gjald er tikið við hesi umbøn.</p></div></section>';
            return ob_get_clean();
        }
        foreach (['verify','access'] as $purpose) if (isset($_GET[$purpose])) {
            $raw=(string)$_GET[$purpose];
            if (!$this->e->linkUsable($raw,$purpose)) {
                echo '<div class="bv-result"><h2>Slóðin er útgingin ella longu nýtt</h2><p>Bið um eina nýggja teldupostleinkju fyri at halda fram. Vit senda hana til teldupostin, sum hoyrir til tekningina.</p>';
                echo $this->form('renew_link','Bið um nýggja teldupost leinkju','<input type="hidden" name="link_token" value="'.esc_attr($raw).'"><input type="hidden" name="link_purpose" value="'.esc_attr($purpose).'">');
                echo '</div><p>Hevur tú ikki longur atgongd til teldupostin, ring +298 716060.</p></section>';
                return ob_get_clean();
            }
            echo '<h2>Vátta fyri at halda fram</h2>'.$this->form($purpose,'Halt fram','<input type="hidden" name="link_token" value="'.esc_attr($raw).'">');
            echo '</section>'; return ob_get_clean();
        }
        $s=$this->e->current();
        if ($s) { $d=$s['data'];
            $onReturn=($_GET['payment']??'')==='return';
            $resultHtml=($onReturn || in_array($s['state'],['active','cancellation_scheduled'],true))?$this->paymentResult($s):'';
            $waiting=str_contains($resultHtml,'data-payment-result="pending"');
            ?>
            <h2><?php echo esc_html($d['product']['name'].' · '.$d['plate']); ?></h2>
            <?php echo $resultHtml; ?>
            <?php if (!$onReturn && in_array($s['state'],['verified','pending_auth'],true) && !$d['paid_through']) echo '<div class="bv-result" role="status"><h2>Telduposturin er váttaður — gjaldið manglar</h2><p><strong>Haldið er ikki virkið enn.</strong> Halt fram til Quickpay og gjald fyrsta gjaldið. Vit vátta haldið og senda tær eina gjaldsváttan, tá gjaldið er móttikið.</p></div>'; ?>
            <p>Støða: <strong><?php echo esc_html($waiting?'Bíðar eftir váttan frá Quickpay':$this->status($s['state'])); ?></strong></p>
            <?php if ($d['end']) echo '<p>Seinasti dagur: '.esc_html(Rules::local($d['end']-1)->format('d-m-Y')).'</p>';
            if ($d['paid_through']) echo '<p>Goldið til: '.esc_html(Rules::local($d['paid_through']-1)->format('d-m-Y')).'</p>';
            if ($d['handover']==='pending_customer_service') echo '<p>Næsta stig: Heinta tín lykil — Tú kanst heinta tín talgilduga lykil í móttøkuni í Vaskihøllini. Minst til at goyma teldupostin við innritan, og tínari 6-tals kotu</p>';
            if ($s['state']==='suspended') echo '<p>Skuldin stendur við. Nýggj mánaðargjøld eru steðgað. Kundatænastan avgreiðir lykilin manuelt.</p>';
            if ($s['state']==='suspended' && !empty($d['restart_offer']) && $d['restart_offer']['expires']>time()) {
                $offer=$d['restart_offer'];
                echo '<h3>Uppskot frá kundatænastuni</h3><p>'.esc_html(number_format($offer['amount']/100,2,',','.')).' kr. við 25% MVG fyri núverandi tíðarskeið til '.esc_html(Rules::local($offer['end']-1)->format('d-m-Y')).'. Eldri skuld verður ikki strikað.</p>';
                echo $this->form('restart','Góðkenn og gjald test-upphædd','<label class="bv-check"><input type="checkbox" name="accept_restart" required> Eg góðkenni upphæddina og tíðarskeiðið. Næsta gjald verður fyrsta dag í næsta mánaði.</label>');
            }
            if (!empty($d['review'])) echo '<p>Kundatænastan má kanna gjald og haldstíð, áðrenn haldið kann byrja aftur.</p>';
            if (!$onReturn && in_array($s['state'],['verified','pending_auth'],true) && !$d['paid_through']) {
                $q=$d['quote'];
                if ($q['expires']<=time()) {
                    echo '<p>Prísdømið er útgingið. Dagfør prísin og kannað upphædd og tíðarskeið, áðrenn tú góðkennir gjaldið. Einki gjald verður tikið við at dagføra prísin.</p>';
                    echo $this->form('requote','Dagfør prís og halt fram til gjald');
                } else {
                echo '<div class="bv-quote"><h3>Fyrsta gjaldið</h3><strong>'.esc_html(number_format($q['amount']/100,2,',','.')).' kr.</strong><p>Frá '.esc_html(Rules::local($q['coverage_start'])->format('d-m-Y')).' til '.esc_html(Rules::local($q['end']-1)->format('d-m-Y')).' · við 25% MVG</p><p>Næsta vanliga mánaðargjald: '.esc_html(number_format($d['base']/100,2,',','.')).' kr. tann '.esc_html(Rules::local($q['end'])->format('d-m-Y')).'. Uppsøgn: verandi mánaður + næsti mánaður.</p></div>';
                echo $this->form('checkout','Gjald og virkja test-haldið í Quickpay','<label class="bv-check"><input type="checkbox" name="accept_quote" required> Eg góðkenni upphædd, haldstíð og test-treytir.</label>');
            }
            }
            foreach ($this->e->store->list('order',$s['id']) as $o) {
                echo '<p>Bílegging '.(int)$o['id'].' · '.esc_html($o['data']['key']).' · '.esc_html(number_format($o['data']['amount']/100,2,',','.')).' kr. · '.esc_html($o['state']==='paid'?'Goldið':$o['state']).'</p>';
                if (!$waiting && $o['state']!=='paid' && $o['data']['end']>time()) echo $this->form('recover','Gjald útistandandi test-gjald','<label class="bv-check"><input type="checkbox" required name="confirm_amount" value="'.(int)$o['data']['amount'].'"> Eg góðkenni hetta gjaldið.</label>');
            }
            if ($d['paid_through'] && !in_array($s['state'],['unverified','ended'],true)) {
                if (!$waiting) echo $this->form('card','Dagfør gjaldskort í Quickpay'.(Gateway::staging()?' TEST':''));
                if (!$d['end']) echo $this->form('cancel','Vátta uppsøgn','<p>Um tú sigur upp í dag, endar haldið '.esc_html(Rules::local(Rules::cancellationEnd(time())-1)->format('d-m-Y')).'.</p>');
                echo '<details><summary>Dagfør seks-siffraðu eyðmerkingarkotuna</summary>'.$this->form('reset_pin','Goym nýggja kotu','<label>Nýggj kota<input name="new_pin" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="off" required></label>').'</details>';
            }
        } else { ?>
        <div class="bv-sub-products"><?php foreach (['bronsa','gull','silvur'] as $key) { $p=$this->e->products()[$key]; if (empty($p['active'])) continue; ?>
            <article class="<?php echo $key==='gull'?'featured':''; ?>"><h2><?php echo esc_html($p['name']); ?></h2><p><?php echo esc_html($p['description']); ?></p><strong><?php echo esc_html(number_format($p['price']/100,0,',','.')); ?> kr./mán.</strong><p>Við 25% MVG</p></article>
        <?php } ?></div>
        <?php if (Gateway::production() && !Gateway::checkoutEnabled()) { echo '<p>Mánaðarhald verður tøkt skjótt. Set teg í samband við kundatænastuna á +298 716060.</p>'; echo $this->form('request_access','Send trygga slóð',$this->field('email','Teldupostur','email')); echo '</section>'; return ob_get_clean(); } ?>
        <h2><?php echo Gateway::staging()?'Tekna test-hald':'Tekna hald'; ?></h2><p><?php if (Gateway::staging()) echo 'Bert góðkendur test-teldupostur kann nýtast. '; ?>Tú stovnar ikki brúkarakontu.</p>
        <form method="post" class="bv-signup"><input type="hidden" name="bv_action" value="signup"><input type="hidden" name="bv_csrf" value="<?php echo esc_attr($this->csrf()); ?>">
        <label>Vaskipakki<select name="plan" required><?php foreach ($this->e->products() as $key=>$p) if (!empty($p['active'])) echo '<option '.selected(sanitize_key($_POST['plan']??$_GET['plan']??''),$key,false).' value="'.esc_attr($key).'">'.esc_html($p['name'].' — '.number_format($p['price']/100,2,',','.').' kr./mán.').'</option>'; ?></select></label>
        <?php foreach (['name'=>'Fornavn','surname'=>'Eftirnavn','phone'=>'Telefon','email'=>'Teldupostur','plate'=>'Nummarpláta'] as $key=>$label) {
            // Staff testing reuses the approved recipient without exposing it to public visitors.
            $default=$key==='email' && Gateway::staging() && current_user_can('bilvask_subscriptions')?get_option('bilvask_sub_test_email',''):'';
            echo $this->field($key,$label,$key==='email'?'email':($key==='phone'?'tel':'text'),sanitize_text_field(wp_unslash($_POST[$key]??$default)));
        } ?>
        <label>Seks-siffrað eyðmerkingarkota<input id="bv-pin" name="pin" pattern="[0-9]{6}" minlength="6" maxlength="6" inputmode="numeric" autocomplete="off" value="<?php $submittedPin=$_POST['pin']??''; echo esc_attr(is_string($submittedPin) && preg_match('/^[0-9]{6}$/D',$submittedPin)?$submittedPin:sprintf('%06d',random_int(0,999999))); ?>" required></label>
        <p>Kotan er bert til eyðmerking í vaskihøllini — ikki til innritan á netinum. Tú kanst skriva tína egnu. Vit senda tær kotuna við telduposti, so tú kanst finna hana aftur.</p>
        <label class="bv-check"><input type="checkbox" name="eligible" <?php checked(!empty($_POST['eligible'])); ?> required> Bilurin er persónbilur ella minni vørubilur, ið hóskar til útgerðina.</label>
        <details><summary><?php echo Gateway::staging()?'Les test-treytir':'Les sølutreytir'; ?></summary><pre><?php echo esc_html(Gateway::staging()?file_get_contents(__DIR__.'/../terms.txt'):Gateway::terms()['text']); ?></pre></details>
        <label class="bv-check"><input type="checkbox" name="terms" <?php checked(!empty($_POST['terms'])); ?> required> Eg góðkenni <?php echo Gateway::staging()?'test-treytirnar':'sølutreytirnar'; ?>. Fyrsta gjaldið verður lutfalsligt, síðan kalendaramánaðir. Uppsøgn er verandi mánaður + næsti mánaður.</label>
        <button class="button" type="submit">Vátta teldupost og sí prís</button></form>
        <details><summary>Havi longu eitt <?php if (Gateway::staging()) echo 'test-'; ?>hald</summary><?php echo $this->form('request_access','Send trygga slóð',$this->field('email','Teldupostur','email')); ?></details>
        <?php } ?>
        <p>Størri akfør og fyrispurningar: <a href="tel:00298716060">+298 716060</a>. Bilrøkt og flogtænasta verða avtalað við kundatænastuna.</p></section>
        <?php return ob_get_clean();
    }
    private function status(string $state): string {
        return ['active'=>'Virkið','cancellation_scheduled'=>'Uppsøgn skrásett','suspended'=>'Steðgað','ended'=>'Endað','payment_issue'=>'Gjaldstrupulleiki','pending_auth'=>'Bíðar eftir gjaldi','verified'=>'Teldupostur váttaður · ikki goldið','unverified'=>'Vátta teldupost'][$state]??$state;
    }
}
