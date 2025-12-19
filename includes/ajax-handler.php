<?php
if (!defined('ABSPATH')) exit;

/**
 * 기사 생성 AJAX
 */
add_action('wp_ajax_ktai_generate', 'ktai_generate_handler');
function ktai_generate_handler() {
    // 보안 체크
    if (!wp_verify_nonce($_POST['nonce'], 'ktai_nonce')) {
        wp_send_json_error(array('message' => '보안 검증 실패'));
    }
    
    if (!is_user_logged_in()) {
        wp_send_json_error(array('message' => '로그인이 필요합니다'));
    }
    
    $user_id = get_current_user_id();
    $blog_id = intval($_POST['blog_id']);
    $blog_name = sanitize_text_field($_POST['blog_name']);
    $press_release = wp_kses_post($_POST['press_release']);
    
    if (empty($press_release) || mb_strlen($press_release) < 100) {
        wp_send_json_error(array('message' => '보도자료가 너무 짧습니다. 최소 100자 이상 입력해주세요.'));
    }
    
    // 크레딧 확인
    $credits = KTAI_Credit_System::get_credits($user_id);
    if ($credits < 1) {
        wp_send_json_error(array('message' => '크레딧이 부족합니다. 충전 후 이용해주세요.', 'need_credits' => true));
    }
    
    // AI 생성
    $result = KTAI_AI_Generator::generate_article($press_release, $blog_id, $blog_name);
    
    if (!$result['success']) {
        wp_send_json_error(array('message' => $result['error'] ?? '기사 생성에 실패했습니다'));
    }
    
    // 크레딧 차감
    KTAI_Credit_System::use_credit($user_id, $blog_id);
    $remaining_credits = KTAI_Credit_System::get_credits($user_id);
    
    wp_send_json_success(array(
        'txt' => $result['txt'],
        'html' => $result['html'],
        'remaining_credits' => $remaining_credits
    ));
}

/**
 * 크레딧 조회 AJAX
 */
add_action('wp_ajax_ktai_get_credits', 'ktai_get_credits_handler');
function ktai_get_credits_handler() {
    if (!is_user_logged_in()) {
        wp_send_json_error(array('message' => '로그인 필요'));
    }
    
    $credits = KTAI_Credit_System::get_credits(get_current_user_id());
    wp_send_json_success(array('credits' => $credits));
}
