<?php
/**
 * Plugin Name: Bilvask Monthly Subscriptions
 * Description: Monthly wash subscriptions, passwordless access and Quickpay recurring payments. Explicit staging/production configuration.
 * Version: 0.3.0
 * Requires at least: 6.6
 * Requires PHP: 8.2
 */
defined('ABSPATH') || exit;
foreach (['Rules','Store','Gateway','MailTemplates','Engine','Front','ContactMailTemplates','ContactMailLog','AdminWorkspace','Admin','Cron'] as $class) require_once __DIR__.'/includes/'.$class.'.php';

register_activation_hook(__FILE__,function() {
    if (!\Bilvask\Subscriptions\Gateway::supported()) wp_die('Configure the approved Bilvask environment before activation.');
    (new \Bilvask\Subscriptions\Store())->install();
    foreach (['administrator','editor'] as $role) { $r=get_role($role); if ($r) $r->add_cap('bilvask_subscriptions'); }
    update_option('bilvask_sub_version','0.3.0',false);
});
// No visitor-driven billing cron is installed. Use the documented server/CLI trigger.
add_action('plugins_loaded',function() {
    if (!\Bilvask\Subscriptions\Gateway::supported()) return;
    $engine=new \Bilvask\Subscriptions\Engine();
    new \Bilvask\Subscriptions\Front($engine);
    // Preserve the editable theme navigation's hierarchy in its mobile link copy.
    add_action('wp_enqueue_scripts',static function() {
        wp_enqueue_script('bilvask-sub-navigation',plugins_url('assets/site-navigation.js',__FILE__),['bilvask-presentation'],'0.2.6',true);
        wp_add_inline_style('bilvask-design','.bv-primary-nav .wp-block-navigation__submenu-container{background:#003c30!important;color:#f3f5ee!important;border:1px solid #62776b!important;min-width:180px}.bv-primary-nav .wp-block-navigation__submenu-container a{padding:12px 18px;color:#f3f5ee}.bv-primary-nav .wp-block-navigation__submenu-container a:hover{color:#82e34d}.mobile-menu-panel .bv-mobile-submenu{padding:0 0 8px 20px;border-left:2px solid #82e34d;margin:0 27px 12px}.mobile-menu-panel .bv-mobile-submenu a{display:flex;align-items:center;min-height:44px;padding:8px 12px;color:#f3f5ee;font-size:15px}.mobile-menu-panel .bv-mobile-submenu a:hover{background:#154d39;color:#82e34d}');
    },30);
    new \Bilvask\Subscriptions\Admin($engine);
    \Bilvask\Subscriptions\AdminWorkspace::observeEnquiries($engine);
    add_filter('wp_mail',[\Bilvask\Subscriptions\ContactMailTemplates::class,'apply'],20);
    // Official WP Mail Logging hook: skip only this plugin's private mail, never contact mail.
    add_filter('wp_mail_logging_before_log_email',function($mail) {
        return \Bilvask\Subscriptions\Engine::$sendingPrivateMail ? null : $mail;
    });
    // Render-time integration keeps Gutenberg source editable and fleet content untouched.
    add_filter('render_block',function($html,$block) use($engine) {
        if (is_admin() || !is_front_page() || ($block['blockName']??'')!=='core/group' || !preg_match('/(?:^|\s)wash-product(?:\s|$)/',$block['attrs']['className']??'')) return $html;
        if (!preg_match('/id="product-(bronsa|gull|silvur)"/',$html,$match)) return $html;
        $key=$match[1]; $p=$engine->products()[$key];
        $html=preg_replace_callback('/(<h3\b[^>]*>)(.*?)(<\/h3>)/s',fn($m)=>$m[1].esc_html($p['name']).$m[3],$html,1);
        $html=preg_replace_callback('/(<p\b[^>]*class="product-tagline"[^>]*>)(.*?)(<\/p>)/s',fn($m)=>$m[1].esc_html($p['description']).$m[3],$html,1);
        $html=preg_replace_callback('/<strong>\s*\d+(?:[.,]\d+)?\s*<small>\s*kr\.\/mán\.<\/small>\s*<\/strong>/u',fn()=>'<strong>'.esc_html(number_format($p['price']/100,2,',','.')).'<small> kr./mán.</small></strong>',$html,1);
        if (!empty($p['active'])) $html=preg_replace('/href="#fyrispurningur"/', 'href="'.esc_url(home_url('/?bilvask-hald=1&plan='.$key)).'"',$html,1);
        return $html;
    },20,2);
    add_action('rest_api_init',function() use($engine) {
        \Bilvask\Subscriptions\Cron::register($engine);
        register_rest_route('bilvask-sub/v1','/callback',['methods'=>'POST','permission_callback'=>'__return_true','callback'=>function($request) use($engine) {
            try {
                if (strlen($request->get_body())>1048576) return new WP_Error('body_size','Invalid body',['status'=>413]);
                $p=$engine->gateway->signed($request->get_body(),$request->get_header('quickpay-checksum-sha256'));
                $resource=strtolower($request->get_header('quickpay-resource-type'));
                if (!in_array($resource,['payment','subscription'],true) || strtolower($p['type']??'')!==$resource) throw new RuntimeException('Invalid resource.');
                $engine->callback($p); return new WP_REST_Response(['received'=>true],200);
            } catch (Throwable $e) { return new WP_Error('callback_review','Callback not applied; reconciliation required.',['status'=>409]); }
        }]);
    });
    if (defined('WP_CLI') && WP_CLI) {
        WP_CLI::add_command('bilvask-subscriptions run',function() use($engine) { $engine->tick(); WP_CLI::success('Subscription task completed.'); });
    }
});
