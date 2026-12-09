<?php
namespace Bilvask\Subscriptions;

final class MailTemplates {
    public static function catalogue(): array {
        return [
            'verify'=>['Vátta teldupost','Kundi','Tá tekning verður stovnað'],
            'pin'=>['Eyðmerkingarkota dagførd','Kundi','Tá kundin broytir seks-siffraðu kotuna'],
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
            'pin'=>['Tín eyðmerkingarkota · Bilvask.fo','Hey {{customer}},\n\nHer er tín dagførda eyðmerkingarkota til vaskihøllina.'],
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
    /** Email-safe layout: escaped content, inline styles, no remote assets or tracking. */
    public static function html(string $event,string $subject,string $body): string {
        $escape=static fn(string $text): string=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $content='';
        foreach (preg_split('/\n\s*\n/',trim($body)) as $paragraph) {
            $lines=[];
            foreach (explode("\n",$paragraph) as $line) {
                // Only our own HTTPS links become buttons; preserve other text safely.
                if (preg_match('~https://[^\s<>]+~u',$line,$match)) {
                    $url=$match[0];
                    if (parse_url($url,PHP_URL_HOST)===parse_url(home_url('/'),PHP_URL_HOST)) {
                        $label=str_contains($url,'verify=')?'Vátta teldupost og halt fram':(str_contains($url,'access=')?'Sí og umsitið títt vaskihald':(str_contains($url,'wp-admin/')?'Opna umsitingina':'Les sølutreytir'));
                        $lines[]='<table role="presentation" cellpadding="0" cellspacing="0" style="margin:20px 0"><tr><td bgcolor="#003e32" style="border-radius:8px"><a href="'.$escape($url).'" style="display:inline-block;padding:15px 22px;color:#ffffff;font:700 16px Arial,sans-serif;text-decoration:none">'.$label.'</a></td></tr></table>';
                        continue;
                    }
                }
                $lines[]=$escape($line);
            }
            $content.='<div style="margin:0 0 20px;font:400 16px/1.65 Arial,Helvetica,sans-serif;color:#173f36">'.implode('<br>',$lines).'</div>';
        }
        $heading=$escape($subject);
        return '<!doctype html><html lang="fo"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$heading.'</title></head><body style="margin:0;padding:0;background:#eef3e8"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3e8"><tr><td align="center" style="padding:28px 12px"><table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border:1px solid #d5e0d0;border-radius:12px"><tr><td bgcolor="#003e32" style="padding:24px 28px;border-radius:12px 12px 0 0"><span style="font:800 28px Arial,sans-serif;color:#ffffff">BilVask<span style="color:#83e54b">.fo</span></span></td></tr><tr><td style="padding:24px 28px 0">'.(Gateway::staging()?'<p style="margin:0 0 20px;padding:10px 12px;background:#edf5e6;color:#285634;font:700 12px/1.5 Arial,sans-serif;letter-spacing:1px">STAGING · TEST — EINGIN VERULIG ATGONGD</p>':'').'<h1 style="margin:0 0 24px;color:#003e32;font:700 28px/1.25 Arial,Helvetica,sans-serif">'.$heading.'</h1>'.$content.'</td></tr><tr><td style="padding:20px 28px;border-top:1px solid #dce5d8;font:400 13px/1.7 Arial,sans-serif;color:#51655c">Bilvask.fo · Sp/f stv14 · V-tal FO566764<br>Lauritsargøta 7 · 100 Tórshavn<br><a href="mailto:info@bilvask.fo" style="color:#006c46">info@bilvask.fo</a> · <a href="tel:+298716060" style="color:#006c46">+298 716060</a><br>Tryggar slóðir eru persónligar. Deil tær ikki við onnur.</td></tr></table></td></tr></table></body></html>';
    }
    public static function redact(string $body): string {
        $body=preg_replace('/(Tín eyðmerkingarkota:\s*)[0-9]{6}/u','$1[kota fjald]',$body);
        return preg_replace('~https?://[^\s<>]*(?:verify|access)=[^\s<>]*~i','[trygg innritanarslóð fjald]',$body);
    }
}
