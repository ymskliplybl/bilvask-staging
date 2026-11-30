<?php
/** Persistent mail queue; only the worker invokes the configured WordPress mailer. */
defined('ABSPATH') || exit;
add_filter('cron_schedules', function ($schedules) {
    $schedules['bilvask_five_minutes'] = ['interval' => 300, 'display' => 'Bilvask: 5 minutes'];
    return $schedules;
});
add_action('init', function () {
    register_post_type('bilvask_enquiry_job', [
        'public' => false, 'show_ui' => false, 'show_in_rest' => false,
        'rewrite' => false, 'supports' => [],
    ]);
    if (!wp_next_scheduled('bilvask_enquiry_sweep')) {
        wp_schedule_event(time() + 60, 'bilvask_five_minutes', 'bilvask_enquiry_sweep');
    }
});
add_action('bilvask_enquiry_sweep', function () {
    $jobs = get_posts([
        'post_type' => 'bilvask_enquiry_job', 'post_status' => 'private',
        'posts_per_page' => 10, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC',
        'meta_query' => ['relation' => 'OR',
            ['key' => '_bv_admin', 'value' => 'pending'],
            ['key' => '_bv_customer', 'value' => 'pending'],
        ],
    ]);
    foreach ($jobs as $id) bilvask_enquiry_deliver((int) $id);
});
add_action('bilvask_enquiry_deliver', 'bilvask_enquiry_deliver');
function bilvask_enquiry_deliver($id) {
    $job = get_post($id);
    if (!$job || $job->post_type !== 'bilvask_enquiry_job') return;
    // Atomic insert prevents a cron sweep and a single event sending simultaneously.
    // Expired locks require review: auto-stealing could duplicate a slow SMTP send.
    $lock = 'bilvask_mail_lock_' . (int) $id;
    if (!add_option($lock, time(), '', false)) return;
    try {
        if ((int) get_post_meta($id, '_bv_next', true) > time()) return;
        $fields = json_decode($job->post_content, true);
        if (!is_array($fields) || empty($fields['email'])) return;
        $attempt = (int) get_post_meta($id, '_bv_attempts', true) + 1;
        update_post_meta($id, '_bv_attempts', $attempt);
        $address = 'info@bilvask.fo';
        foreach (['admin', 'customer'] as $kind) {
            if (get_post_meta($id, '_bv_' . $kind, true) !== 'pending') continue;
            $admin = $kind === 'admin';
            try {
                $sent = wp_mail(
                    $admin ? $address : $fields['email'],
                    $admin ? 'Bilvask.fo – Nýggjur fyrispurningur av heimasíðuni' : 'Vit hava móttikið tín fyrispurning',
                    $admin ? bilvask_enquiry_admin_message($fields) : bilvask_enquiry_customer_message($fields['date']),
                    ['From: Bilvask.fo <' . $address . '>',
                        'Reply-To: ' . ($admin ? $fields['email'] : $address),
                        'Content-Type: text/html; charset=UTF-8']
                );
            } catch (Throwable $error) {
                $sent = false; // Do not store exception text containing credentials or customer data.
            }
            update_post_meta($id, '_bv_' . $kind, $sent ? 'accepted' : ($attempt >= 3 ? 'failed' : 'pending'));
        }
        $pending = get_post_meta($id, '_bv_admin', true) === 'pending'
            || get_post_meta($id, '_bv_customer', true) === 'pending';
        if ($pending) {
            $next = time() + ($attempt === 1 ? 300 : 900);
            update_post_meta($id, '_bv_next', $next);
            wp_schedule_single_event($next, 'bilvask_enquiry_deliver', [(int) $id]);
        } else {
            update_post_meta($id, '_bv_finished', time());
        }
    } finally {
        delete_option($lock);
    }
}
add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) return;
    $failed = new WP_Query([
        'post_type' => 'bilvask_enquiry_job', 'post_status' => 'private', 'posts_per_page' => 1,
        'fields' => 'ids', 'meta_query' => ['relation' => 'OR',
            ['key' => '_bv_admin', 'value' => 'failed'], ['key' => '_bv_customer', 'value' => 'failed'],
        ],
    ]);
    if ($failed->have_posts()) echo '<div class="notice notice-error"><p>Bilvask: Teldupostar í bíðirøðini kundu ikki sendast. Kanna teldupostskipanina og bíðirøðina.</p></div>';
});

add_action('admin_menu', function () {
    add_management_page('Bilvask teldupostar', 'Bilvask teldupostar', 'manage_options', 'bilvask-mail-queue', function () {
        if (!current_user_can('manage_options')) return;
        $page = max(1, absint($_GET['paged'] ?? 1));
        $query = new WP_Query(['post_type' => 'bilvask_enquiry_job', 'post_status' => 'private',
            'posts_per_page' => 20, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC']);
        echo '<div class="wrap"><h1>Bilvask teldupostar</h1><p>accepted: latið teldupostskipanini; móttøka í postkassanum er ikki staðfest.</p><table class="widefat"><thead><tr><th>ID</th><th>Stovnað</th><th>Umsiting</th><th>Kundi</th><th>Royndir</th><th>Lás</th></tr></thead><tbody>';
        foreach ($query->posts as $job) {
            echo '<tr>';
            foreach ([$job->ID, $job->post_date, get_post_meta($job->ID, '_bv_admin', true),
                get_post_meta($job->ID, '_bv_customer', true), get_post_meta($job->ID, '_bv_attempts', true),
                get_option('bilvask_mail_lock_' . $job->ID) ? 'Læst — kanna um arbeiðið er steðgað' : '—'] as $value) {
                echo '<td>' . esc_html((string) $value) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo wp_kses_post(paginate_links(['base' => add_query_arg('paged', '%#%'), 'current' => $page, 'total' => $query->max_num_pages]));
        echo '</div>';
    });
});
