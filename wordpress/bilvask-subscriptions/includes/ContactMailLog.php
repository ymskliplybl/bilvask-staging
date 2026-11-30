<?php
namespace Bilvask\Subscriptions;

/** Read-only projection of existing WP Mail Logging contact records. */
final class ContactMailLog {
    public const ADMIN_SUBJECT='Bilvask.fo – Nýggjur fyrispurningur av heimasíðuni';
    public const CUSTOMER_SUBJECT='Vit hava móttikið tín fyrispurning';
    public static function records(): array {
        global $wpdb;
        $table=$wpdb->prefix.'wpml_mails';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table) return [];
        $all=[]; $after=0;
        do {
            $batch=$wpdb->get_results($wpdb->prepare("SELECT mail_id, timestamp, receiver, subject, message, headers, error FROM $table WHERE mail_id>%d AND (subject IN (%s,%s) OR headers LIKE %s) ORDER BY mail_id ASC LIMIT 250",$after,self::ADMIN_SUBJECT,self::CUSTOMER_SUBJECT,'%X-Bilvask-Contact:%'),ARRAY_A)?:[];
            foreach ($batch as $row) {
                $after=(int)$row['mail_id'];
                // Defensive exact match even under a case-insensitive database collation.
                $kind=ContactMailTemplates::kind($row['subject'],$row['headers']??[]);
                if (!$kind) continue;
                $plain=html_entity_decode(strip_tags(preg_replace('~</(?:p|div|tr|h[1-6])>|<br\s*/?>~i',"\n",(string)($row['message']??''))),ENT_QUOTES,'UTF-8');
                try { $at=(new \DateTimeImmutable($row['timestamp'],wp_timezone()))->getTimestamp(); } catch (\Throwable $ignored) { $at=0; }
                $all[]=['id'=>$after,'kind'=>'contact_mail','owner'=>0,'ref'=>'wpml:'.$after,'state'=>empty($row['error'])?'transport_accepted':'failed',
                    'data'=>['source'=>'contact','to'=>$row['receiver'],'subject'=>$row['subject'],'event'=>$kind==='admin'?'Kontakt · Admin':'Kontakt · kundaváttan','at'=>$at,'body'=>MailTemplates::redact($plain)]];
            }
        } while (count($batch)===250);
        return $all;
    }
    public static function merge(array $subscriptions,array $contacts): array {
        foreach ($subscriptions as &$mail) $mail['data']['source']='subscription';
        unset($mail);
        $all=array_merge($subscriptions,$contacts);
        usort($all,fn($a,$b)=>(($b['data']['at']??0)<=>($a['data']['at']??0))?:strcmp($b['ref'],$a['ref']));
        return $all;
    }
}
