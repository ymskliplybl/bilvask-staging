<?php
namespace Bilvask\Subscriptions;

/** Hosting-triggered staging scheduler. No visitor-driven WordPress cron. */
final class Cron {
    public static function issue(): string {
        $raw=bin2hex(random_bytes(32));
        update_option(Gateway::option('cron_hash'),hash('sha256',$raw),false);
        update_option(Gateway::option('cron_enabled'),true,false);
        return rest_url('bilvask-sub/v1/scheduler').'?key='.$raw;
    }
    public static function authorized(string $raw): bool {
        $hash=get_option(Gateway::option('cron_hash'),'');
        return Gateway::supported() && (!Gateway::production() || Gateway::liveEnabled()) && get_option(Gateway::option('cron_enabled'),false) && preg_match('/^[a-f0-9]{64}$/D',$raw) && is_string($hash) && strlen($hash)===64 && hash_equals($hash,hash('sha256',$raw));
    }
    public static function register(Engine $engine): void {
        register_rest_route('bilvask-sub/v1','/scheduler',[
            'methods'=>'GET',
            'permission_callback'=>fn($request)=>self::authorized((string)$request->get_param('key')),
            'callback'=>function() use($engine) {
                $start=\time(); $status=200; $errors=0;
                try {
                    $engine->tick(true);
                    $errors=(int)get_option(Gateway::option('scheduler_errors'),0);
                    if ($errors) $status=503;
                } catch (\Throwable $ex) { $status=503; $errors=1; }
                $result=['started'=>$start,'finished'=>\time(),'status'=>$status,'errors'=>$errors];
                update_option(Gateway::option('cron_result'),$result,false);
                if ($status===200) update_option(Gateway::option('cron_last_success'),\time(),false);
                $response=new \WP_REST_Response(['ok'=>$status===200,'errors'=>$errors],$status);
                $response->header('Cache-Control','no-store, private, max-age=0');
                $response->header('X-Robots-Tag','noindex, nofollow');
                return $response;
            }
        ]);
    }
}
