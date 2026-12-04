<?php
if (!defined('ABSPATH')) exit;
/**
 * 기사 AI 크레딧 카드 결제 — Dodo Payments (2026-11-24)
 *  · 묶음 가격·크레딧 수는 서버가 정한다: /var/www/html/includes/kt-dodo-simple.php 의 kt_ds_ktai_plans().
 *  · 확정은 kt_ds_settle_payment() 한 곳(결제 후 돌아온 화면·Dodo 웹훅). 결제 번호마다 한 번만 적립한다.
 */
if (is_readable('/var/www/html/includes/kt-dodo-simple.php')) require_once '/var/www/html/includes/kt-dodo-simple.php';

add_action('wp_ajax_ktai_create_checkout', 'ktai_create_checkout_session');

function ktai_create_checkout_session() {
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_nonce')) {
        wp_send_json_error('보안 검증 실패');
    }
    if (!is_user_logged_in()) {
        wp_send_json_error('로그인이 필요합니다');
    }
    if (!function_exists('kt_ds_ready') || !kt_ds_ready('KTAI_KRW')) {
        wp_send_json_error('카드 결제를 준비하고 있습니다. 계좌이체를 이용해 주세요.');
    }
    $plan  = sanitize_key($_POST['plan'] ?? '');
    $plans = kt_ds_ktai_plans();
    if (!isset($plans[$plan])) {
        wp_send_json_error('잘못된 플랜입니다');
    }
    $user = wp_get_current_user();
    $s = kt_ds_checkout('KTAI_KRW', 'ktai', (int) $plans[$plan]['price'], (string) $user->user_email,
        (string) ($user->display_name ?: $user->user_login),
        admin_url('admin.php?page=kt-article-ai&payment=dodo'),
        array('user_id' => (int) $user->ID, 'plan' => $plan, 'blog_id' => (int) get_current_blog_id()));
    if (!$s) {
        wp_send_json_error('결제 화면을 열지 못했습니다. 잠시 후 다시 시도하거나 계좌이체를 이용해 주세요.');
    }
    kt_ds_ktai_open($s['ref'], array('u' => (int) $user->ID, 'p' => $plan));   // 웹훅을 놓쳐도 매시 점검이 찾게
    wp_send_json_success(array('url' => $s['url']));
}

// 결제 뒤 돌아온 화면: Dodo 는 성공·실패 모두 payment_id·status 를 붙여 돌려보낸다. 주소만 믿지 않고 Dodo 에 다시 묻는다.
add_action('admin_init', function () {
    if (($_GET['page'] ?? '') !== 'kt-article-ai' || ($_GET['payment'] ?? '') !== 'dodo') return;
    $to  = admin_url('admin.php?page=kt-article-ai');
    $pid = sanitize_text_field(wp_unslash($_GET['payment_id'] ?? ''));
    $res = null;
    if ($pid !== '' && preg_match('/^[A-Za-z0-9_]+$/', $pid) && function_exists('kt_ds_settle_payment')) {
        try { $res = kt_ds_settle_payment($pid, kt_bp_mode(), 'ktai'); } catch (Throwable $e) { error_log('[ktai dodo] return ' . $e->getMessage()); }
    }
    wp_safe_redirect($to . '&payment=' . (in_array($res, array('paid', 'already'), true) ? 'done' : 'dodo_wait'));
    exit;
});
add_action('admin_notices', function () {
    if (($_GET['page'] ?? '') !== 'kt-article-ai' || ($_GET['payment'] ?? '') !== 'dodo_wait') return;
    echo '<div class="notice notice-info"><p>⏳ 결제를 확인하고 있습니다. 결제를 마치셨다면 몇 분 뒤 이 화면을 새로고침해 주세요. 결제하지 않으셨다면 청구된 금액은 없습니다.</p></div>';
});
