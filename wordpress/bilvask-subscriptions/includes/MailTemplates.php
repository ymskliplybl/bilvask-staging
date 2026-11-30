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
        $saved=get_option('bilvask_sub_templates',[])[$key]??null;
        if ($saved && $saved!==['subject'=>'{{subject}}','body'=>'{{message}}']) return $saved;
        $copy=[
            'verify'=>['Vátta tín teldupost · Bilvask.fo','Hey {{customer}},\n\nTakk fyri tína tekning. Vátta tín teldupost við slóðini niðanfyri og halt síðani fram til gjald. Haldið verður virkið, tá gjaldið er váttað.'],
            'access'=>['Umsit títt vaskihald · Bilvask.fo','Hey {{customer}},\n\nHer er tín trygga slóð til at síggja og umsita vaskihaldið.'],
            'receipt'=>['Gjaldið er móttikið · {{product}}','Hey {{customer}},\n\nGjaldið er váttað. Sí tíðarskeið, gjaldsupplýsingar og næstu stig niðanfyri. Tú skalt ikki gjalda aftur fyri sama tíðarskeið.'],
            'handover'=>['Lykil at avgreiða · {{plate}}','Ein kundi hevur goldið fyrsta gjaldið. Avgreið lykilin og skráset handanina í kundatænastuni.'],
            'failure'=>['Kanna gjaldið fyri títt vaskihald','Hey {{customer}},\n\nVit hava ikki fingið gjaldið váttað. Sí orsøk, freist og næsta stig niðanfyri.'],
            'card'=>['Gjaldskortið er dagført','Hey {{customer}},\n\nNýggja gjaldsheimildin er váttað.'],
            'cancellation'=>['Uppsøgnin er móttikin','Hey {{customer}},\n\nVit hava skrásett tína uppsøgn. Sí seinasta haldsdag niðanfyri.'],
            'suspend'=>['Títt vaskihald er steðgað','Hey {{customer}},\n\nGjaldið er ikki váttað innan freistina. Set teg í samband við kundatænastuna um at byrja aftur.'],
            'ended'=>['Títt vaskihald er endað','Hey {{customer}},\n\nTítt vaskihald er nú endað. Takk fyri hesa ferð.'],
            'price'=>['Fráboðan um prísbroyting','Hey {{customer}},\n\nLes nýggja prísin, gildisdagin og møguleikan at siga upp niðanfyri.'],
            'restart'=>['Byrja títt vaskihald aftur','Hey {{customer}},\n\nKundatænastan hevur fyrireikað eitt uppskot. Kanna upphædd og tíðarskeið, áðrenn tú góðkennir.'],
        ];
        [$subject,$intro]=$copy[$key]??['{{subject}}',''];
        return ['subject'=>$subject,'body'=>str_replace('\\n',"\n",$intro)."\n\n{{message}}\n\nVinarliga\nBilvask.fo · +298 716060"];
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
