<?php
/**
 * Plugin Name: KT 기사생성 AI
 * Plugin URI: https://thekoreantoday.com
 * Description: AI 기반 보도자료 → 기사 자동 변환 시스템 (SEO 최적화)
 * Version: 1.0.0
 * Author: The Korean Today
 * Author URI: https://thekoreantoday.com
 * License: GPL v2 or later
 * Text Domain: kt-article-ai
 * Network: true
 */

if (!defined('ABSPATH')) {
    exit;
}

// 상수 정의
define('KTAI_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('KTAI_PLUGIN_URL', plugin_dir_url(__FILE__));
define('KTAI_VERSION', '1.0.0');

// 필수 파일 로드
require_once KTAI_PLUGIN_DIR . 'includes/credit-system.php';
require_once KTAI_PLUGIN_DIR . 'includes/pattern-analyzer.php';
require_once KTAI_PLUGIN_DIR . 'includes/ai-generator.php';
require_once KTAI_PLUGIN_DIR . 'includes/admin-page.php';
require_once KTAI_PLUGIN_DIR . 'includes/ajax-handler.php';
require_once KTAI_PLUGIN_DIR . 'includes/card-dodo.php';   // 카드 결제 (Dodo Payments)
require_once KTAI_PLUGIN_DIR . 'includes/publish-system.php';
require_once KTAI_PLUGIN_DIR . 'includes/brand-awards-article.php';
require_once KTAI_PLUGIN_DIR . 'includes/spot-article.php';

// 플러그인 활성화 시
function ktai_activate() {
    global $wpdb;
    
    // 크레딧 테이블 생성
    $table_name = $wpdb->base_prefix . 'ktai_credits';
    $charset_collate = $wpdb->get_charset_collate();
    
    $sql = "CREATE TABLE IF NOT EXISTS $table_name (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        user_id bigint(20) NOT NULL,
        credits int(11) NOT NULL DEFAULT 0,
        plan_type varchar(20) DEFAULT 'free',
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY user_id (user_id)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    // 사용 기록 테이블
    $log_table = $wpdb->base_prefix . 'ktai_usage_log';
    $sql2 = "CREATE TABLE IF NOT EXISTS $log_table (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        user_id bigint(20) NOT NULL,
        blog_id bigint(20) NOT NULL,
        action_type varchar(50) DEFAULT 'generate',
        credits_used int(11) DEFAULT 1,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY blog_id (blog_id)
    ) $charset_collate;";
    
    dbDelta($sql2);
}
register_activation_hook(__FILE__, 'ktai_activate');

// 신규 가입자 자동 무료 9건 (= 3 크레딧 × 3건) 지급
define('KTAI_SIGNUP_BONUS', 9);
function ktai_grant_signup_bonus($user_id) {
    if (KTAI_Credit_System::get_credits($user_id) > 0) return;
    KTAI_Credit_System::add_credits($user_id, KTAI_SIGNUP_BONUS, 'signup_bonus');
}
add_action('user_register', 'ktai_grant_signup_bonus');
add_action('wpmu_new_user', 'ktai_grant_signup_bonus');

// 관리자 메뉴 추가
function ktai_admin_menu() {
    add_menu_page(
        'AI 기사생성',
        '✨ AI 기사생성',
        'edit_posts', // 글 작성 권한 있는 사람만
        'kt-article-ai',
        'ktai_admin_page',
        'dashicons-edit-page',
        27
    );
    
    // 슈퍼 관리자만 볼 수 있는 크레딧 관리
    if (is_super_admin()) {
        add_submenu_page(
            'kt-article-ai',
            '크레딧 관리',
            '💰 크레딧 관리',
            'manage_network',
            'kt-article-ai-credits',
            'ktai_credits_admin_page'
        );
    }
}
add_action('admin_menu', 'ktai_admin_menu');

// 스크립트/스타일 로드
function ktai_admin_scripts($hook) {
    if (strpos($hook, 'kt-article-ai') === false) {
        return;
    }
    
    wp_enqueue_script('jquery');
    
    // PDF.js 라이브러리
    wp_enqueue_script('pdf-js', 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js', array(), '3.11.174', true);
    
    wp_enqueue_script('ktai-admin', KTAI_PLUGIN_URL . 'assets/js/article-generator.js', array('jquery', 'pdf-js'), KTAI_VERSION . '.' . time(), true);
    wp_enqueue_style('ktai-admin', KTAI_PLUGIN_URL . 'assets/css/article-generator.css', array(), KTAI_VERSION . '.' . time());
    
    // AJAX 데이터
    wp_localize_script('ktai-admin', 'ktai_ajax', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('ktai_nonce'),
        'user_id' => get_current_user_id(),
        'blog_id' => get_current_blog_id(),
        'blog_name' => get_bloginfo('name')
    ));
}
add_action('admin_enqueue_scripts', 'ktai_admin_scripts');
