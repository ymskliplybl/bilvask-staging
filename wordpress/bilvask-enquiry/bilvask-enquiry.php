<?php
/**
 * Plugin Name: Bilvask Homepage Enquiries
 * Version: 1.1.0
 */

defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', function () {
    if (!is_front_page()) {
        return;
    }
    wp_enqueue_script('bilvask-enquiry', plugins_url('enquiry.js', __FILE__), [], '1.1.0', true);
    wp_localize_script('bilvask-enquiry', 'bilvaskEnquiry', [
        'url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('bilvask_enquiry'),
    ]);
});

add_action('wp_ajax_bilvask_enquiry', 'bilvask_send_enquiry');
add_action('wp_ajax_nopriv_bilvask_enquiry', 'bilvask_send_enquiry');

function bilvask_send_enquiry() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !check_ajax_referer('bilvask_enquiry', 'nonce', false)) {
        wp_send_json_error('Endurles síðuna og royn aftur.', 403);
    }
    $fields = [];
    foreach (['name' => 150, 'email' => 254, 'phone' => 40, 'service' => 100, 'vehicle' => 100, 'date' => 10, 'plan' => 100, 'notes' => 1000] as $key => $limit) {
        $raw = $_POST[$key] ?? '';
        if (!is_string($raw) || strlen($raw) > $limit * 4) {
            wp_send_json_error('Kanna upplýsingarnar og royn aftur.', 400);
        }
        $fields[$key] = sanitize_textarea_field(wp_unslash($raw));
    }
    if (!$fields['name'] || !is_email($fields['email']) || !$fields['service']) {
        wp_send_json_error('Skriva navn og ein gildugan teldupostbústað.', 400);
    }
    $address = 'info@bilvask.fo';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ip_key = 'bilvask_enquiry_' . substr(wp_hash($ip), 0, 32);
    $email_key = 'bilvask_enquiry_' . substr(wp_hash(strtolower($fields['email'])), 0, 32);
    if (get_transient($ip_key) || get_transient($email_key)) {
        wp_send_json_error('Bíða eina løtu og royn aftur.', 429);
    }
    set_transient($ip_key, 1, MINUTE_IN_SECONDS);
    set_transient($email_key, 1, 5 * MINUTE_IN_SECONDS);

    $id = wp_insert_post([
        'post_type' => 'bilvask_enquiry_job', 'post_status' => 'private',
        'post_title' => 'Fyrispurningur ' . wp_generate_uuid4(),
        'post_content' => wp_slash(wp_json_encode($fields)),
        'meta_input' => ['_bv_admin' => 'pending', '_bv_customer' => 'pending', '_bv_attempts' => 0],
    ], true);
    if (is_wp_error($id) || !$id) {
        delete_transient($ip_key);
        delete_transient($email_key);
        wp_send_json_error('Fyrispurningurin kundi ikki goymast. Royn aftur ella ring til okkara.', 503);
    }
    // Store first. The recurring worker also recovers jobs if scheduling fails.
    wp_schedule_single_event(time() + 10, 'bilvask_enquiry_deliver', [(int) $id]);
    wp_send_json_success('Vit hava móttikið tín fyrispurning. Váttanin verður send við telduposti. Ynskti dagurin er ikki váttaður.');
}

require_once __DIR__ . '/queue.php';

function bilvask_enquiry_customer_message(string $date): string {
    $html = '<div lang="fo" style="max-width:600px;margin:auto;padding:24px;font:16px/1.5 Arial,sans-serif;color:#17332d">';
    $html .= '<p style="margin:0;color:#35624e;font-size:13px;font-weight:bold">BILVASK.FO</p>';
    $html .= '<h1 style="font-size:24px;margin:4px 0 12px">Vit hava móttikið tín fyrispurning</h1>';
    $html .= '<p style="margin:0 0 20px">Takk fyri tín fyrispurning. Vit seta okkum í samband við teg.</p>';
    $html .= '<div style="padding:16px;background:#edf4ef;border-left:4px solid #35624e">';
    if ($date !== '') {
        $html .= '<p style="margin:0 0 4px">Ynsktur dagur: ' . esc_html($date) . '</p>';
        $html .= '<p style="margin:0"><strong>Ynskti dagurin er ikki váttaður.</strong></p>';
    } else {
        $html .= '<p style="margin:0"><strong>Eingin tíð er bílagd.</strong></p>';
    }
    return $html . '</div><p style="margin:20px 0 0">Vinarliga<br>Bilvask.fo</p></div>';
}

function bilvask_enquiry_admin_message(array $fields): string {
    $sections = [
        'Sambandsupplýsingar' => ['name' => 'Navn', 'email' => 'Teldupostur', 'phone' => 'Telefon'],
        'Upplýsingar um tænastuna' => ['service' => 'Tænasta', 'vehicle' => 'Bilslag', 'date' => 'Ynsktur dagur', 'plan' => 'Vaskipakki'],
    ];
    $html = '<div lang="fo" style="max-width:600px;margin:auto;padding:24px;font:16px/1.5 Arial,sans-serif;color:#17332d">';
    $html .= '<p style="margin:0;color:#35624e;font-size:13px;font-weight:bold">BILVASK.FO</p>';
    $html .= '<h1 style="font-size:24px;margin:4px 0 12px">Nýggjur fyrispurningur</h1>';
    $html .= '<p style="margin:0 0 20px">Ein kundi hevur sent ein fyrispurning frá heimasíðuni. Svara hesum telduposti fyri at seta teg í samband við kundan.</p>';
    foreach ($sections as $title => $labels) {
        $html .= '<h2 style="font-size:17px;margin:20px 0 8px">' . esc_html($title) . '</h2>';
        $html .= '<table style="width:100%;border-collapse:collapse">';
        foreach ($labels as $key => $label) {
            if ($fields[$key] === '') {
                continue;
            }
            $html .= '<tr><th scope="row" style="padding:8px;text-align:left;vertical-align:top;border-bottom:1px solid #d9e4de">'
                . esc_html($label) . '</th><td style="padding:8px;overflow-wrap:anywhere;border-bottom:1px solid #d9e4de">'
                . esc_html($fields[$key]) . '</td></tr>';
        }
        $html .= '</table>';
    }
    if ($fields['notes'] !== '') {
        $html .= '<h2 style="font-size:17px;margin:20px 0 8px">Viðmerking</h2>';
        $html .= '<p style="margin:0;padding:12px;background:#edf4ef;overflow-wrap:anywhere">' . nl2br(esc_html($fields['notes'])) . '</p>';
    }
    return $html . '<p style="margin:20px 0 0;font-size:13px;color:#35624e">Ynsktur dagur er ikki ein váttað bílegging.</p></div>';
}
