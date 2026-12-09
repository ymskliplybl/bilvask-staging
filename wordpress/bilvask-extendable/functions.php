<?php
/** Bilvask presentation and one-time, explicit content import. */
defined('ABSPATH') || exit;
add_filter('render_block_core/image',function($content,$block){
    if(strpos($block['attrs']['className']??'','brand-image')===false)return $content;
    return preg_replace('/(<a\b[^>]*\bhref=)["\x27][^"\x27]*["\x27]/i','$1"'.esc_url(home_url('/')).'"',$content,1);
},10,2);
add_action('after_setup_theme', function () {
    add_theme_support('editor-styles');
    add_editor_style('design.css');
});
add_filter('body_class', function ($classes) { $classes[]='bilvask-site'; return $classes; });
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('bilvask-design', get_stylesheet_directory_uri().'/design.css', [], (string) filemtime(get_stylesheet_directory().'/design.css'));
    wp_add_inline_style('bilvask-design', bilvask_asset_variables());
    wp_enqueue_script('bilvask-presentation',get_stylesheet_directory_uri().'/presentation.js', [], '1.1.0',true);
    wp_add_inline_script('bilvask-presentation','window.bilvaskPresentation='.wp_json_encode(['logo'=>bilvask_asset_url('bilvask-logo.png'),'fleet'=>is_page('floti'),'home'=>home_url('/'),'front'=>is_front_page()]).';','before');
});
function bilvask_asset_url($name) {
    $map=get_option('bilvask_media_map',[]);
    return isset($map[$name]) ? wp_get_attachment_url($map[$name]) : get_stylesheet_directory_uri().'/assets/'.$name;
}
function bilvask_asset_variables() {
    $css=':root{';
    foreach (array_keys(get_option('bilvask_media_map',[])) as $name) $css.='--bv-'.str_replace('.','-',$name).':url("'.esc_url(bilvask_asset_url($name)).'");';
    return $css.'}';
}
function bilvask_resolve_content($content) {
    $content=preg_replace_callback('/\{\{asset:([\w.-]+)\}\}/',function($m){return esc_url(bilvask_asset_url($m[1]));},$content);
    return preg_replace_callback('/<!-- wp:image (\{[^\n]+\}) -->(.*?)<!-- \/wp:image -->/s',function($m){
        $attrs=json_decode($m[1],true);$html=$m[2];
        if(preg_match('/<img[^>]+src="([^"]+)"/',$html,$src)){
            $name=basename(wp_parse_url(html_entity_decode($src[1]),PHP_URL_PATH));$map=get_option('bilvask_media_map',[]);
            if(isset($map[$name])){$attrs['id']=(int)$map[$name];$html=preg_replace('/(<img\b[^>]*?)(\s*\/?>)/','$1 class="wp-image-'.(int)$map[$name].'"$2',$html,1);}
        }
        return '<!-- wp:image '.wp_json_encode($attrs,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).' -->'.$html.'<!-- /wp:image -->';
    },$content);
}
add_action('enqueue_block_editor_assets',function(){wp_add_inline_style('wp-edit-blocks',bilvask_asset_variables());});
add_action('admin_menu',function(){add_theme_page('Bilvask import','Bilvask import','manage_options','bilvask-import','bilvask_import_screen');});
function bilvask_import_screen() {
    if (!current_user_can('manage_options')) return;
    echo '<div class="wrap"><h1>Bilvask native-block import</h1>';
    if (get_option('bilvask_import_complete')) {
        echo '<p>Import complete. Pages, media, template parts and patterns are editable in WordPress.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('bilvask_refresh');echo '<input type="hidden" name="action" value="bilvask_refresh"><input type="submit" class="button" value="Apply imported-page refinements"></form></div>';return;
    }
    echo '<p>Imports original assets, creates Heim and Floti, and sets Heim as the front page. Existing pages and integrations are preserved.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('bilvask_import');
    echo '<input type="hidden" name="action" value="bilvask_import"><input type="submit" class="button button-primary" value="Import Bilvask website"></form></div>';
}
add_action('admin_post_bilvask_import',function(){
    if (!current_user_can('manage_options')) wp_die('Not authorized');
    check_admin_referer('bilvask_import');
    if (get_option('bilvask_import_complete')) wp_safe_redirect(admin_url('themes.php?page=bilvask-import'));
    if (get_option('bilvask_import_complete')) exit;
    require_once ABSPATH.'wp-admin/includes/file.php';
    require_once ABSPATH.'wp-admin/includes/media.php';
    require_once ABSPATH.'wp-admin/includes/image.php';
    // Keep originals of the three front-page settings for a straightforward rollback.
    if (!get_option('bilvask_previous_frontpage')) update_option('bilvask_previous_frontpage',[
        'show_on_front'=>get_option('show_on_front'),'page_on_front'=>get_option('page_on_front'),'page_for_posts'=>get_option('page_for_posts')],false);
    $map=get_option('bilvask_media_map',[]);
    foreach(glob(get_stylesheet_directory().'/assets/*') as $file){
        $name=basename($file); if(isset($map[$name]) && get_post($map[$name])) continue;
        $tmp=wp_tempnam($name); if(!$tmp || !copy($file,$tmp)) wp_die('Unable to prepare media: '.esc_html($name));
        $id=media_handle_sideload(['name'=>$name,'tmp_name'=>$tmp],0);
        if(is_wp_error($id)) wp_die(esc_html($id->get_error_message()));
        $map[$name]=$id; update_option('bilvask_media_map',$map,false);
        $alt=['bilvask-logo.png'=>'BilVask.fo','bilvask-hero.png'=>'Sniðmynd av BilVask.fo','service_interior.jpg'=>'Bilvask innan','service_exterior.jpg'=>'Bilvask uttan','service_fleet.jpg'=>'Loysnir til bilflotar','travel-wash-reference.png'=>'Sniðmynd av reinum bili við flogvøll og einum flogfari'];
        update_post_meta($id,'_wp_attachment_image_alt',$alt[$name]??'');
    }
    $contact=bilvask_resolve_content(file_get_contents(get_stylesheet_directory().'/content/contact.html'));
    $contact_id=get_option('bilvask_contact_pattern');
    if(!$contact_id){$contact_id=wp_insert_post(['post_type'=>'wp_block','post_status'=>'publish','post_title'=>'Bilvask — Samband','post_content'=>wp_slash($contact)],true);if(is_wp_error($contact_id))wp_die(esc_html($contact_id->get_error_message()));update_option('bilvask_contact_pattern',$contact_id,false);}
    foreach(['header','footer'] as $part){
        $content=bilvask_resolve_content(file_get_contents(get_stylesheet_directory().'/content/'.$part.'.html'));
        $id=wp_insert_post(['post_type'=>'wp_template_part','post_status'=>'publish','post_name'=>'bilvask-'.$part,'post_title'=>'Bilvask '.ucfirst($part),'post_content'=>wp_slash($content)],true);
        if(is_wp_error($id))wp_die(esc_html($id->get_error_message()));
        wp_set_object_terms($id,get_stylesheet(),'wp_theme');wp_set_object_terms($id,$part,'wp_template_part_area');
    }
    $ids=[];
    foreach(['home'=>['heim','Heim'],'fleet'=>['floti','Floti']] as $file=>$info){
        $existing=get_page_by_path($info[0]);
        if($existing && !get_post_meta($existing->ID,'_bilvask_created',true))wp_die('Existing page requires review: '.esc_html($info[0]));
        $content=bilvask_resolve_content(file_get_contents(get_stylesheet_directory().'/content/'.$file.'.html'));
        $content=str_replace('{{pattern:contact}}','<!-- wp:block {"ref":'.(int)$contact_id.'} /-->',$content);
        $id=wp_insert_post(['ID'=>$existing?$existing->ID:0,'post_type'=>'page','post_status'=>'publish','post_name'=>$info[0],'post_title'=>$info[1],'post_content'=>wp_slash($content)],true);
        if(is_wp_error($id))wp_die(esc_html($id->get_error_message()));
        update_post_meta($id,'_wp_page_template','page-bilvask');update_post_meta($id,'_bilvask_created',1);$ids[$file]=$id;
    }
    update_option('show_on_front','page');update_option('page_on_front',$ids['home']);
    update_option('bilvask_page_ids',$ids,false); update_option('bilvask_import_complete',1,false);
    wp_safe_redirect(admin_url('themes.php?page=bilvask-import'));exit;
});
add_action('admin_post_bilvask_refresh',function(){
    if(!current_user_can('manage_options'))wp_die('Not authorized');check_admin_referer('bilvask_refresh');
    foreach(get_option('bilvask_page_ids',[]) as $file=>$id){
        if(!get_post_meta($id,'_bilvask_created',true))continue;
        $content=bilvask_resolve_content(file_get_contents(get_stylesheet_directory().'/content/'.$file.'.html'));
        $content=str_replace('{{pattern:contact}}','<!-- wp:block {"ref":'.(int)get_option('bilvask_contact_pattern').'} /-->',$content);
        wp_update_post(['ID'=>$id,'post_content'=>wp_slash($content)]);
    }
    $contact_id=get_option('bilvask_contact_pattern');
    if($contact_id)wp_update_post(['ID'=>$contact_id,'post_content'=>wp_slash(bilvask_resolve_content(file_get_contents(get_stylesheet_directory().'/content/contact.html')))]);
    foreach(['header','footer'] as $part){
        $posts=get_posts(['post_type'=>'wp_template_part','name'=>'bilvask-'.$part,'post_status'=>'publish','numberposts'=>1,'tax_query'=>[['taxonomy'=>'wp_theme','field'=>'name','terms'=>get_stylesheet()]]]);
        if($posts)wp_update_post(['ID'=>$posts[0]->ID,'post_content'=>wp_slash(bilvask_resolve_content(file_get_contents(get_stylesheet_directory().'/content/'.$part.'.html')))]);
    }
    wp_safe_redirect(admin_url('themes.php?page=bilvask-import&refined=1'));exit;
});
add_filter('render_block_core/navigation-link',function($content){
    return is_page('floti')?str_replace('href="#um-okkum"','href="#fyrimunir"',$content):$content;
});
add_action('init',function(){
    if (!get_option('bilvask_import_complete')) return;
    register_block_pattern_category('bilvask',['label'=>'Bilvask']);
    foreach(['services-home'=>'Tænastur — privat','services-fleet'=>'Tænastur — floti','products'=>'Vaskipakkar','travel'=>'Bilvask meðan tú ferðast'] as $file=>$title){
        $path=get_stylesheet_directory().'/content/'.$file.'.html';
        if(file_exists($path))register_block_pattern('bilvask/'.$file,['title'=>$title,'categories'=>['bilvask'],'content'=>bilvask_resolve_content(file_get_contents($path))]);
    }
});
