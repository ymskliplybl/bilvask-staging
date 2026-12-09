<?php
namespace Bilvask\Subscriptions;

/** Presentation only: keep the existing contact plugin's transport and dynamic details. */
final class ContactMailTemplates {
    public static function defaults(): array {
        return [
            'admin'=>['subject'=>'Bilvask.fo – Nýggjur fyrispurningur av heimasíðuni','title'=>'Nýggjur fyrispurningur','intro'=>'Ein kundi hevur sent ein fyrispurning frá heimasíðuni. Svara hesum telduposti fyri at seta teg í samband við kundan.','closing'=>'Ynsktur dagur er ikki ein váttað bílegging.'],
            'customer'=>['subject'=>'Vit hava móttikið tín fyrispurning','title'=>'Vit hava móttikið tín fyrispurning','intro'=>'Takk fyri tín fyrispurning. Vit seta okkum í samband við teg.','closing'=>"Vinarliga\nBilvask.fo"],
        ];
    }
    public static function get(string $key): array { return array_merge(self::defaults()[$key],get_option('bilvask_contact_templates',[])[$key]??[]); }
    public static function save(string $key,array $input): void {
        if (!isset(self::defaults()[$key])) throw new \DomainException('Unknown contact template.');
        $t=[];
        foreach (['subject'=>200,'title'=>200,'intro'=>4000,'closing'=>2000] as $field=>$max) {
            $value=trim(strip_tags(str_replace(["\r\n","\r"],"\n",(string)($input[$field]??''))));
            if ($value==='' || strlen($value)>$max || (in_array($field,['subject','title'],true) && strpbrk($value,"\r\n")!==false)) throw new \DomainException('Fill every template field. Subject/title: max 200; introduction: 4000; closing: 2000 characters. No line breaks in subject/title.');
            $t[$field]=$value;
        }
        $all=get_option('bilvask_contact_templates',[]); $all[$key]=$t; update_option('bilvask_contact_templates',$all,false);
    }
    public static function kind(string $subject,$headers=[]): string {
        if (is_string($headers) && preg_match('/^a:\d+:/',$headers)) {
            $decoded=@unserialize($headers,['allowed_classes'=>false,'max_depth'=>8]);
            if (is_array($decoded)) $headers=array_filter($decoded,'is_string');
        }
        if (is_array($headers)) {
            $lines=[]; foreach ($headers as $key=>$value) if (is_string($value)) $lines[]=is_string($key)?$key.': '.$value:$value;
            $headers=implode("\n",$lines);
        } else $headers=(string)$headers;
        $headers=str_replace('\\n',"\n",$headers);
        if (preg_match('/(?:^|\n)X-Bilvask-Contact:\s*(admin|customer)\s*(?:\r?\n|$)/i',$headers,$m)) return strtolower($m[1]);
        foreach (self::defaults() as $key=>$t) if ($subject===$t['subject']) return $key;
        return '';
    }
    public static function message(string $kind,string $html): string {
        $old=self::defaults()[$kind]; $t=self::get($kind);
        $tags=['title'=>'<h1 style="font-size:24px;margin:4px 0 12px">','intro'=>'<p style="margin:0 0 20px">','closing'=>$kind==='admin'?'<p style="margin:20px 0 0;font-size:13px;color:#35624e">':'<p style="margin:20px 0 0">'];
        foreach ($tags as $field=>$open) {
            if ($t[$field]===$old[$field]) continue;
            $close=$field==='title'?'</h1>':'</p>';
            $before=$open.str_replace("\n",'<br>',esc_html($old[$field])).$close;
            $after=$open.str_replace("\n",'<br>',esc_html($t[$field])).$close;
            $html=str_replace($before,$after,$html);
        }
        return $html;
    }
    public static function apply(array $mail): array {
        // Match the known original contact subjects, never subscription or unrelated mail.
        $kind=''; foreach (self::defaults() as $key=>$t) if (($mail['subject']??'')===$t['subject']) $kind=$key;
        if (!$kind) return $mail;
        $mail['message']=self::message($kind,(string)$mail['message']);
        $mail['subject']=self::get($kind)['subject'];
        $headers=$mail['headers']??[];
        if (!is_array($headers)) $headers=$headers!==''?preg_split('/\r?\n/',$headers):[];
        $headers[]='X-Bilvask-Contact: '.$kind; $mail['headers']=$headers;
        return $mail;
    }
}
