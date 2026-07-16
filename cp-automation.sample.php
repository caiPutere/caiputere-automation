<?php
/**
 * CP Automation — Architecture Sample (public)
 *
 * Redacted excerpt from the production WordPress plugin behind caiPutere.ro.
 * NOT installable as-is: sidecar modules, Forminator field IDs, content filters,
 * full UI templates, and secrets are omitted or generalized.
 *
 * Production plugin: cp-automation.php (kept local, not in this repo).
 *
 * @see README.md
 */

if (!defined('ABSPATH')) exit;

/* ============================================================
   MODULAR BOOTSTRAP — sidecar files load only if present
============================================================ */
$cp_sidecars = [
    'cp-premium-design.php',
    'cp-premium-design-v3.php',
    'cp-premium-form.php',
    'cp-edit-premium.php',
    'cp-self-service.php',
    'cp-edit-layout.php',
    'cp-premium-listing.php',
    'cp-homepage-recent.php',
    'cp-adaptive-layout.php',
    'cp-form-fullwidth.php',
    'cp-alege-plan.php',
    'cp-turnstile-keepalive.php',
    'cp-gallery-compress.php',
];
foreach ($cp_sidecars as $file) {
    $path = __DIR__ . '/' . $file;
    if (file_exists($path)) {
        require_once $path;
    }
}

/* ============================================================
   WEBHOOK TOKEN
   Production: set CP_AUTOMATION_TOKEN before this file loads
   (wp-config.php or the local production copy of cp-automation.php).
   This sample always ships with an empty default.
============================================================ */
if (!defined('CP_AUTOMATION_TOKEN')) {
    define('CP_AUTOMATION_TOKEN', '');
}

/* REDACTED: production-only page slugs (magic-link edit, plan picker, etc.) */
if (!defined('CP_EDIT_PAGE_SLUG')) {
    define('CP_EDIT_PAGE_SLUG', 'edit-page-slug-redacted');
}

register_activation_hook(__FILE__, function () {
    cp_register_cpt_and_tax();
    flush_rewrite_rules(false);
});
register_deactivation_hook(__FILE__, function () {
    flush_rewrite_rules(false);
});

add_action('init', 'cp_register_cpt_and_tax', 0);

function cp_register_cpt_and_tax() {
    register_post_type('firma', [
        'labels' => ['name' => 'Firme', 'singular_name' => 'Firmă'],
        'public' => true,
        'publicly_queryable' => true,
        'query_var' => true,
        'has_archive' => false,
        'rewrite' => ['slug' => '', 'with_front' => false],
        'supports' => ['title', 'editor', 'thumbnail'],
        'show_in_rest' => true,
        'menu_icon' => 'dashicons-store',
    ]);

    register_taxonomy('cp_cat', ['firma'], [
        'label' => 'Categorii',
        'public' => true,
        'hierarchical' => false,
        'rewrite' => ['slug' => 'cat'],
        'show_in_rest' => true,
    ]);

    register_post_meta('firma', cp_edit_lock_key(), [
        'type' => 'integer',
        'single' => true,
        'default' => 0,
        'show_in_rest' => true,
        'auth_callback' => function () { return current_user_can('edit_posts'); },
    ]);

    add_shortcode('cp_firma', 'cp_shortcode_firma_sample');
    add_shortcode('cp_firme', 'cp_shortcode_firme');
    add_shortcode('cp_edit_firma', 'cp_shortcode_edit_firma_sample');
}

/* ============================================================
   ROOT PERMALINKS — /<slug>/ for published firma posts
============================================================ */
function cp_cached_get_page_by_path($slug, $output = OBJECT, $post_types = ['firma']) {
    $slug = trim((string) $slug);
    if ($slug === '') return null;

    $pt_key = is_array($post_types) ? implode('|', $post_types) : (string) $post_types;
    $key = 'pbt:' . md5($slug . '|' . $pt_key);

    $cached = wp_cache_get($key, 'cp_automation');
    if ($cached !== false) return $cached ?: null;

    $p = get_page_by_path($slug, $output, $post_types);
    wp_cache_set($key, $p ?: 0, 'cp_automation', 300);
    return $p ?: null;
}

add_filter('request', function ($vars) {
    if (is_admin()) return $vars;
    if (!empty($vars['post_type']) && $vars['post_type'] === 'firma') return $vars;

    $slug = '';
    if (!empty($vars['pagename']) && is_string($vars['pagename'])) {
        $slug = trim($vars['pagename'], '/');
    } elseif (!empty($vars['name']) && is_string($vars['name'])) {
        $slug = trim($vars['name'], '/');
    }
    if ($slug === '' || strpos($slug, '/') !== false) return $vars;
    if (preg_match('~\.(php|html|js|css|png|jpg|jpeg|webp|svg|ico|txt|xml|json|map)$~i', $slug)) return $vars;

    if (cp_cached_get_page_by_path($slug, OBJECT, ['page', 'post'])) return $vars;

    $p = cp_cached_get_page_by_path($slug, OBJECT, ['firma']);
    if ($p && $p->post_type === 'firma' && $p->post_status === 'publish') {
        $vars['post_type'] = 'firma';
        $vars['name'] = $slug;
        unset($vars['pagename'], $vars['page']);
    }
    return $vars;
}, 1);

add_filter('post_type_link', function ($permalink, $post) {
    if (is_object($post) && $post->post_type === 'firma') {
        return home_url('/' . $post->post_name . '/');
    }
    return $permalink;
}, 10, 2);

/* ============================================================
   REST — webhook intake (auth inside callback)
   REDACTED: photo upload / delete / reorder handlers not included
============================================================ */
add_action('rest_api_init', function () {
    register_rest_route('cp/v1', '/forminator', [
        'methods' => 'POST',
        'permission_callback' => '__return_true',
        'callback' => 'cp_receive_forminator',
    ]);

    // Production also registers token-gated routes for:
    // photo-upload, photo-delete-live, photo-delete-pending,
    // photos-reorder, firma-delete — implementations omitted here.
});

function cp_log($label, $payload) {
    return; // disabled in production sample
}

function cp_get_field($data, $key) {
    if (!is_array($data)) return '';

    $keys = [$key];
    if (strpos($key, '-') !== false) $keys[] = str_replace('-', '_', $key);
    if (strpos($key, '_') !== false) $keys[] = str_replace('_', '-', $key);

    foreach ($keys as $k) {
        if (array_key_exists($k, $data)) {
            $v = $data[$k];
            if (is_array($v) && array_key_exists('value', $v)) {
                return is_scalar($v['value']) ? trim((string) $v['value']) : '';
            }
            if (is_scalar($v)) return trim((string) $v);
        }
        foreach (['fields', 'field_data_array'] as $bag) {
            if (!isset($data[$bag]) || !is_array($data[$bag])) continue;
            foreach ($data[$bag] as $f) {
                if (!is_array($f)) continue;
                $name = $f['name'] ?? $f['field_id'] ?? $f['id'] ?? '';
                if ($name === $k) {
                    $val = $f['value'] ?? '';
                    return is_scalar($val) ? trim((string) $val) : '';
                }
            }
        }
    }
    return '';
}

function cp_parse_cui($cui_raw) {
    $raw = strtoupper(trim((string) $cui_raw));
    $clean = str_replace([' ', "\t", "\n", "\r", '.', '-'], '', $raw);
    $has_ro = (strpos($clean, 'RO') === 0);
    $numeric = $has_ro ? substr($clean, 2) : $clean;

    return [
        'raw' => $raw,
        'clean' => $clean,
        'numeric' => preg_replace('~\D+~', '', $numeric),
        'has_ro' => $has_ro,
    ];
}

function cp_extract_cat_from_url($u) {
    $parts = @parse_url((string) $u);
    $query = $parts['query'] ?? '';
    if ($query === '') return '';
    parse_str($query, $qs);
    return sanitize_title((string) ($qs['cat'] ?? ''));
}

function cp_resolve_category_slug($data, $hidden_raw) {
    $h = sanitize_title((string) $hidden_raw);
    if ($h !== '' && $h !== 'slug') return $h;

    foreach (['_wp_http_referer', 'referer_url', 'current_url'] as $k) {
        $cat = cp_extract_cat_from_url($data[$k] ?? '');
        if ($cat !== '') return $cat;
    }
    return $h;
}

/**
 * REDACTED: production maps concrete Forminator field IDs to business fields.
 * IDs are intentionally omitted from this public sample.
 */
function cp_webhook_field_map() {
    return [
        'nume_legal'  => 'FORMINATOR_FIELD_REDACTED',
        'nume_public' => 'FORMINATOR_FIELD_REDACTED',
        'cui'         => 'FORMINATOR_FIELD_REDACTED',
        'email'       => 'FORMINATOR_FIELD_REDACTED',
        'judet'       => 'FORMINATOR_FIELD_REDACTED',
        'oras'        => 'FORMINATOR_FIELD_REDACTED',
        'adresa'      => 'FORMINATOR_FIELD_REDACTED',
        'telefon'     => 'FORMINATOR_FIELD_REDACTED',
        'whatsapp'    => 'FORMINATOR_FIELD_REDACTED',
        'servicii'    => 'FORMINATOR_FIELD_REDACTED',
        'categorie'   => 'FORMINATOR_FIELD_REDACTED',
        'upload_main' => 'FORMINATOR_FIELD_REDACTED',
        'upload_gallery' => 'FORMINATOR_FIELD_REDACTED',
    ];
}

function cp_webhook_extract_payload(array $data) {
    $map = cp_webhook_field_map();
    $cui_in = cp_parse_cui(cp_get_field($data, $map['cui']));

    return [
        'nume_legal'  => trim(cp_get_field($data, $map['nume_legal'])),
        'nume_public' => trim(cp_get_field($data, $map['nume_public'])),
        'cui'         => $cui_in,
        'email'       => trim(cp_get_field($data, $map['email'])),
        'judet'       => trim(cp_get_field($data, $map['judet'])),
        'oras'        => trim(cp_get_field($data, $map['oras'])),
        'adresa'      => trim(cp_get_field($data, $map['adresa'])),
        'telefon'     => trim(cp_get_field($data, $map['telefon'])),
        'whatsapp'    => trim(cp_get_field($data, $map['whatsapp'])),
        'servicii'    => trim(cp_get_field($data, $map['servicii'])),
        'cat'         => cp_resolve_category_slug($data, cp_get_field($data, $map['categorie'])),
        'upload_main' => trim(cp_get_field($data, $map['upload_main'])),
        'gallery'     => [], // upload parsing helpers redacted
    ];
}

function cp_webhook_verify_token(WP_REST_Request $req) {
    $expected = (string) CP_AUTOMATION_TOKEN;
    $token = (string) $req->get_header('x-cp-token');
    $data = $req->get_json_params();
    if (!is_array($data)) $data = [];

    if ($token === '' && isset($data['token'])) $token = (string) $data['token'];
    if ($token === '' && isset($_GET['token'])) $token = (string) $_GET['token'];

    if ($expected !== '' && ($token === '' || !hash_equals($expected, $token))) {
        return new WP_REST_Response(['ok' => false, 'error' => 'unauthorized'], 401);
    }
    return null;
}

/**
 * Webhook: create-only by CUI. Never overwrites an existing firma.
 */
function cp_receive_forminator(WP_REST_Request $req) {
    $auth_err = cp_webhook_verify_token($req);
    if ($auth_err instanceof WP_REST_Response) return $auth_err;

    $data = $req->get_json_params();
    if (!is_array($data)) $data = [];

    $p = cp_webhook_extract_payload($data);
    if ($p['nume_legal'] === '' || $p['cui']['numeric'] === '') {
        return new WP_REST_Response(['ok' => false, 'error' => 'missing_required'], 400);
    }

    $existing = get_posts([
        'post_type' => 'firma',
        'post_status' => 'any',
        'meta_key' => 'cp_cui',
        'meta_value' => $p['cui']['numeric'],
        'posts_per_page' => 1,
        'fields' => 'ids',
    ]);

    if (!empty($existing)) {
        $post_id = (int) $existing[0];
        $slug = (string) get_post_field('post_name', $post_id);
        // Production sends admin + applicant emails here (templates redacted).
        return new WP_REST_Response([
            'ok' => true,
            'note' => 'existing_not_overwritten',
            'post_id' => $post_id,
            'slug' => $slug,
            'url' => home_url('/' . $slug . '/'),
        ], 200);
    }

    $slug_source = $p['nume_public'] !== '' ? $p['nume_public'] : $p['nume_legal'];
    $source_slug = sanitize_title($slug_source);
    $slug_final = cp_build_firma_slug_strict($source_slug, $p['cui']['numeric'], 0);

    $post_id = wp_insert_post([
        'post_type' => 'firma',
        'post_status' => 'pending',
        'post_title' => $p['nume_legal'],
        'post_name' => $slug_final,
        'post_content' => '[cp_firma]',
    ], true);

    if (is_wp_error($post_id) || !$post_id) {
        return new WP_REST_Response(['ok' => false, 'error' => 'insert_failed'], 500);
    }

    update_post_meta($post_id, 'cp_source_slug', $source_slug);
    update_post_meta($post_id, 'cp_cui', $p['cui']['numeric']);
    update_post_meta($post_id, 'cp_cui_raw', $p['cui']['raw']);
    update_post_meta($post_id, 'cp_nume_public', $p['nume_public']);
    update_post_meta($post_id, 'cp_email', $p['email']);
    update_post_meta($post_id, 'cp_oras', $p['oras']);
    update_post_meta($post_id, 'cp_judet', $p['judet']);
    update_post_meta($post_id, 'cp_adresa', $p['adresa']);
    update_post_meta($post_id, 'cp_telefon', $p['telefon']);
    update_post_meta($post_id, 'cp_whatsapp', $p['whatsapp']);
    update_post_meta($post_id, 'cp_servicii', $p['servicii']);
    update_post_meta($post_id, cp_edit_lock_key(), 0);

    if ($p['cat']) {
        if (!term_exists($p['cat'], 'cp_cat')) {
            wp_insert_term(ucwords(str_replace('-', ' ', $p['cat'])), 'cp_cat', ['slug' => $p['cat']]);
        }
        wp_set_object_terms($post_id, [$p['cat']], 'cp_cat', false);
    }

    do_action('cp_firma_created', $post_id, $p['email']);

    return new WP_REST_Response([
        'ok' => true,
        'post_id' => $post_id,
        'slug' => $slug_final,
        'url' => home_url('/' . $slug_final . '/'),
    ], 200);
}

function cp_firma_slug_taken_any($slug, $exclude_post_id = 0) {
    $slug = sanitize_title((string) $slug);
    if ($slug === '') return true;

    $q = get_posts([
        'post_type' => 'firma',
        'post_status' => 'any',
        'name' => $slug,
        'posts_per_page' => 1,
        'fields' => 'ids',
        'exclude' => [(int) $exclude_post_id],
    ]);
    return !empty($q);
}

function cp_build_firma_slug_strict($desired, $cui_numeric, $exclude_post_id = 0) {
    $desired = sanitize_title((string) $desired);
    $cui_numeric = preg_replace('~\D+~', '', (string) $cui_numeric);
    if ($desired === '') {
        $desired = $cui_numeric ? ('firma-' . $cui_numeric) : 'firma';
    }

    if (cp_cached_get_page_by_path($desired, OBJECT, ['page', 'post'])) {
        $desired = $cui_numeric ? ($desired . '-' . $cui_numeric) : ($desired . '-firma');
    }

    if (cp_firma_slug_taken_any($desired, $exclude_post_id)) {
        $base = sanitize_title($cui_numeric ? ($desired . '-' . $cui_numeric) : ($desired . '-1'));
        if (!cp_firma_slug_taken_any($base, $exclude_post_id) && !cp_cached_get_page_by_path($base, OBJECT, ['page', 'post'])) {
            return $base;
        }
        for ($i = 2; $i <= 20; $i++) {
            $try = sanitize_title($base . '-' . $i);
            if (!cp_firma_slug_taken_any($try, $exclude_post_id) && !cp_cached_get_page_by_path($try, OBJECT, ['page', 'post'])) {
                return $try;
            }
        }
        return $base;
    }
    return $desired;
}

add_action('transition_post_status', function ($new_status, $old_status, $post) {
    if (!is_object($post) || $post->post_type !== 'firma' || $new_status !== 'publish') return;

    $source = sanitize_title((string) get_post_meta($post->ID, 'cp_source_slug', true));
    if ($source === '') return;

    $final = cp_build_firma_slug_strict($source, (string) get_post_meta($post->ID, 'cp_cui', true), (int) $post->ID);
    if ($final !== '' && (string) $post->post_name !== (string) $final) {
        wp_update_post(['ID' => (int) $post->ID, 'post_name' => $final]);
    }

    if ($old_status !== 'publish') {
        // Production: activation email + GDPR notice to business owner (template redacted).
        do_action('cp_firma_published', $post->ID, $final);
    }
}, 20, 3);

/* ============================================================
   ADMIN — edit lock + CUI uniqueness guard
============================================================ */
function cp_edit_lock_key() { return 'cp_edit_lock'; }

function cp_meta_fields_def() {
    return [
        ['key' => 'cp_cui', 'label' => 'CUI (numeric)', 'type' => 'text'],
        ['key' => 'cp_nume_public', 'label' => 'Nume public', 'type' => 'text'],
        ['key' => 'cp_email', 'label' => 'Email', 'type' => 'text'],
        ['key' => 'cp_is_premium', 'label' => 'Premium activ (0/1)', 'type' => 'text'],
        ['key' => 'cp_premium_expires_at', 'label' => 'Expirare Premium', 'type' => 'text'],
        // Full meta schema exists in production (locations, gallery, proforma, etc.)
    ];
}

function cp_find_firma_id_by_cui($cui_numeric, $exclude_post_id = 0) {
    $cui_numeric = preg_replace('~\D+~', '', (string) $cui_numeric);
    if ($cui_numeric === '') return 0;

    $q = get_posts([
        'post_type' => 'firma',
        'post_status' => 'any',
        'meta_key' => 'cp_cui',
        'meta_value' => $cui_numeric,
        'posts_per_page' => 1,
        'fields' => 'ids',
        'exclude' => [(int) $exclude_post_id],
    ]);
    return !empty($q) ? (int) $q[0] : 0;
}

/* ============================================================
   MAGIC LINK — passwordless edit for business owners
============================================================ */
add_action('cp_firma_created', 'cp_send_magic_link_email', 10, 2);

function cp_send_magic_link_email($post_id, $email) {
    $post_id = (int) $post_id;
    $email = sanitize_email((string) $email);
    if (!$post_id || !is_email($email)) return;

    $token = bin2hex(random_bytes(32));
    update_post_meta($post_id, 'cp_edit_token', $token);
    update_post_meta($post_id, 'cp_edit_email', $email);
    update_post_meta($post_id, 'cp_edit_token_created', time());

    $edit_page = get_permalink(get_page_by_path(CP_EDIT_PAGE_SLUG)) ?: home_url('/' . CP_EDIT_PAGE_SLUG . '/');
    $magic_link = add_query_arg('token', $token, $edit_page);

    // Production: plain-text email with link + security notice (template redacted).
    wp_mail($email, 'Link editare pagină firmă', $magic_link);
}

function cp_resolve_post_by_token($token) {
    $token = sanitize_text_field((string) $token);
    if ($token === '') return 0;

    $posts = get_posts([
        'post_type' => 'firma',
        'post_status' => 'any',
        'posts_per_page' => 1,
        'meta_key' => 'cp_edit_token',
        'meta_value' => $token,
        'fields' => 'ids',
    ]);
    return !empty($posts) ? (int) $posts[0] : 0;
}

add_action('wp_head', function () {
    if (!is_page(CP_EDIT_PAGE_SLUG)) return;
    echo '<meta name="referrer" content="no-referrer">' . "\n";
}, 1);

add_action('template_redirect', function () {
    if (!is_page(CP_EDIT_PAGE_SLUG)) return;
    if (!headers_sent()) {
        header('Referrer-Policy: no-referrer');
    }
}, 1);

function cp_shortcode_edit_firma_sample($atts = []) {
    $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
    if ($token === '') {
        return '<p>Link invalid. Verificați emailul primit la înregistrare.</p>';
    }

    $post_id = cp_resolve_post_by_token($token);
    if (!$post_id) {
        return '<p>Link invalid sau expirat.</p>';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cp_edit_nonce'])) {
        if (!wp_verify_nonce($_POST['cp_edit_nonce'], 'cp_edit_firma_' . $post_id)) {
            return '<p>Eroare de securitate. Reîncărcați pagina.</p>';
        }
        if (cp_process_edit_save($post_id) === 'suspect') {
            return '<p>Conținut nepermis. Modificările nu au fost salvate.</p>';
        }
    }

    // Production: full dark-glass edit UI, photo manager, self-delete (redacted).
    return '<p>Formular editare firmă — UI redactat din sample public.</p>';
}

/**
 * REDACTED: production loads a private blocklist (words + link rules in free-text fields).
 */
function cp_get_content_blocklist() {
    return apply_filters('cp_content_blocklist', []);
}

function cp_process_edit_save($post_id) {
    $post_id = (int) $post_id;
    $incoming = isset($_POST['cp_edit']) && is_array($_POST['cp_edit']) ? $_POST['cp_edit'] : [];
    if (!$post_id || empty($incoming)) return;

    $blocklist = cp_get_content_blocklist();
    $text_fields = ['cp_servicii', 'cp_adresa'];

    foreach ($text_fields as $key) {
        if (!isset($incoming[$key])) continue;
        $val = strtolower((string) $incoming[$key]);

        foreach ($blocklist as $term) {
            if ($term !== '' && strpos($val, strtolower((string) $term)) !== false) {
                do_action('cp_edit_suspect_content', $post_id, $key, 'blocklist');
                return 'suspect';
            }
        }
        if (preg_match('~https?://|www\.~i', $val)) {
            do_action('cp_edit_suspect_content', $post_id, $key, 'link');
            return 'suspect';
        }
    }

    foreach ($incoming as $key => $value) {
        if (strpos((string) $key, 'cp_') !== 0) continue;
        update_post_meta($post_id, sanitize_key($key), sanitize_text_field((string) $value));
    }
    return 'ok';
}

/* ============================================================
   PREMIUM — subscription state helpers
============================================================ */
function cp_premium_status($post_id) {
    $post_id = (int) $post_id;
    if ($post_id <= 0) return 'free';

    if ((string) get_post_meta($post_id, 'cp_is_premium', true) !== '1') return 'free';

    $expires_at = (string) get_post_meta($post_id, 'cp_premium_expires_at', true);
    if ($expires_at === '') return 'active';

    $diff_days = (strtotime($expires_at) - strtotime(date('Y-m-d'))) / DAY_IN_SECONDS;
    if ($diff_days < 0) return 'expired';
    if ($diff_days <= 30) return 'expiring';
    return 'active';
}

function cp_is_premium($post_id) {
    $st = cp_premium_status($post_id);
    return ($st === 'active' || $st === 'expiring');
}

/* ============================================================
   LISTING — shortcode [cp_firme] with category context
============================================================ */
add_action('wp_enqueue_scripts', function () {
    $css = '
    .cp-list{max-width:1200px;margin:0 auto}
    .cp-cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
    @media(min-width:900px){.cp-cards{grid-template-columns:repeat(4,minmax(0,1fr));}}
    .cp-item{border-radius:18px;border:1px solid rgba(255,255,255,.14);text-decoration:none;display:block}
    ';
    wp_register_style('cp-style-sample', false);
    wp_enqueue_style('cp-style-sample');
    wp_add_inline_style('cp-style-sample', $css);
});

function cp_shortcode_firme($atts = []) {
    $atts = shortcode_atts(['cat' => '', 'limit' => 24], $atts, 'cp_firme');

    $cat = sanitize_title((string) $atts['cat']);
    if ($cat === '' && isset($_GET['cat'])) {
        $cat = sanitize_title((string) $_GET['cat']);
    }
    if ($cat === '' && is_singular()) {
        $cat = sanitize_title((string) get_post_field('post_name', get_the_ID()));
    }

    $limit = max(1, min(200, (int) $atts['limit']));
    $tax_query = [];
    if ($cat !== '') {
        $tax_query[] = ['taxonomy' => 'cp_cat', 'field' => 'slug', 'terms' => [$cat]];
    }

    $q = new WP_Query([
        'post_type' => 'firma',
        'post_status' => ['publish'],
        'posts_per_page' => $limit,
        'orderby' => 'date',
        'order' => 'DESC',
        'tax_query' => $tax_query,
    ]);

    if (!$q->have_posts()) {
        return '<div class="cp-list"><div class="cp-empty">Momentan nu există firme listate aici.</div></div>';
    }

    ob_start();
    echo '<div class="cp-list"><div class="cp-cards">';
    while ($q->have_posts()) {
        $q->the_post();
        $id = get_the_ID();
        $thumb = get_the_post_thumbnail_url($id, 'medium');
        echo '<a class="cp-item" href="' . esc_url(get_permalink($id)) . '">';
        if ($thumb) {
            echo '<img src="' . esc_url($thumb) . '" alt="">';
        }
        echo '<div class="cp-item-body"><strong>' . esc_html(get_the_title($id)) . '</strong></div>';
        echo '</a>';
    }
    echo '</div></div>';
    wp_reset_postdata();
    return ob_get_clean();
}

function cp_shortcode_firma_sample($atts = []) {
    // Production: full firm mini-site (gallery, map, contact, premium layout).
    if (!is_singular('firma')) return '';
    return '<p>Pagină firmă — template complet redactat din sample public.</p>';
}

/* ============================================================
   END OF PUBLIC SAMPLE
   Full plugin (~5000+ lines) includes: premium design CSS, photo
   moderation REST, GDPR map loader, email lifecycle, self-service
   upgrade, Turnstile keepalive, and admin tooling.
============================================================ */
