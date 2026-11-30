<?php
namespace Bilvask\Subscriptions;

final class MailTemplates {
    public static function catalogue(): array {
        return [
            'verify'=>['Vátta teldupost','Kundi','Tá tekning verður stovnað'],
            'access'=>['Trygg innritan','Kundi','Tá kundin biður um atgongd'],
            'receipt'=>['Gjaldsváttan / virkið hald','Kundi','Eftir váttað capture; fyrsta gjald hevur lykilupplýsingar'],
            'handover'=>['Nýggjur lykil til avgreiðslu','Admin','Bert eftir fyrsta váttaða gjald'],
            'failure'=>['Gjaldstrupulleiki','Kundi','Fyrsta miseydnaða gjald ella endurnýggjan'],
            'card'=>['Gjaldskort dagført','Kundi','Eftir váttaða nýggja gjaldsheimild'],
            'cancellation'=>['Uppsøgn móttikin','Kundi','Tá haldið verður sagt upp'],
            'suspend'=>['Haldið er steðgað','Kundi','Tá freistin fyri gjald er farin'],
            'ended'=>['Haldið er endað','Kundi','Tá uppsagnartíðin er farin'],
            'price'=>['Príshækking','Kundi','Verndað fráboðan við uppsagnarfreist'],
            'restart'=>['Uppskot um at byrja aftur','Kundi','Eftir manuella viðgerð hjá kundatænastu'],
        ];
    }
    public static function get(string $key): array {
        return get_option('bilvask_sub_templates',[])[$key]??['subject'=>'{{subject}}','body'=>'{{message}}'];
    }
    public static function save(string $key,string $subject,string $body): void {
        if (!isset(self::catalogue()[$key])) throw new \DomainException('Unknown email template.');
        $subject=trim(strip_tags($subject)); $body=trim(strip_tags($body));
        if (str_contains($subject,'{{message}}') || !$subject || strlen($subject)>200 || strpbrk($subject,"\r\n")!==false || strlen($body)>12000 || substr_count($body,'{{message}}')!==1) throw new \DomainException('Use one {{message}} in the body to preserve payment facts, deadlines and secure links. Subject: 1–200 characters; body: up to 12000.');
        preg_match_all('/\{\{[^}]+\}\}/',$subject.$body,$matches);
        foreach ($matches[0] as $token) if (!in_array($token,['{{subject}}','{{message}}','{{customer}}','{{plate}}','{{product}}'],true)) throw new \DomainException('Unknown template placeholder.');
        $all=get_option('bilvask_sub_templates',[]); $all[$key]=compact('subject','body'); update_option('bilvask_sub_templates',$all,false);
    }
    public static function render(string $event,string $subject,string $body,array $customer): array {
        $key=explode(':',$event)[0]; $t=self::get($key);
        $values=['{{subject}}'=>$subject,'{{message}}'=>$body,'{{customer}}'=>trim(($customer['name']??'').' '.($customer['surname']??'')),'{{plate}}'=>$customer['plate']??'','{{product}}'=>$customer['product']['name']??''];
        return ['subject'=>preg_replace('/[\r\n]+/',' ',strtr($t['subject'],$values)),'body'=>strtr($t['body'],$values)];
    }
    public static function redact(string $body): string {
        return preg_replace('~https?://[^\s<>]*(?:verify|access)=[^\s<>]*~i','[trygg innritanarslóð fjald]',$body);
    }
}
