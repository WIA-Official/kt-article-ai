<?php
if (!defined('ABSPATH')) exit;

/**
 * 크레딧 시스템
 */
class KTAI_Credit_System {
    
    // 가격표
    public static $plans = array(
        'trial' => array('name' => '맛보기', 'price' => 15000, 'credits' => 10),
        'basic' => array('name' => '기본', 'price' => 45000, 'credits' => 30),
        'pro' => array('name' => '실속', 'price' => 75000, 'credits' => 50)
    );
    
    /**
     * 사용자 크레딧 조회
     */
    public static function get_credits($user_id) {
        global $wpdb;
        $table = $wpdb->base_prefix . 'ktai_credits';
        
        $credits = $wpdb->get_var($wpdb->prepare(
            "SELECT credits FROM $table WHERE user_id = %d",
            $user_id
        ));
        
        return $credits !== null ? intval($credits) : 0;
    }
    
    /**
     * 크레딧 추가
     */
    public static function add_credits($user_id, $amount, $plan_type = 'manual') {
        global $wpdb;
        $table = $wpdb->base_prefix . 'ktai_credits';
        
        // 기존 레코드 확인
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE user_id = %d",
            $user_id
        ));
        
        if ($exists) {
            $wpdb->query($wpdb->prepare(
                "UPDATE $table SET credits = credits + %d, plan_type = %s WHERE user_id = %d",
                $amount, $plan_type, $user_id
            ));
        } else {
            $wpdb->insert($table, array(
                'user_id' => $user_id,
                'credits' => $amount,
                'plan_type' => $plan_type
            ));
        }
        
        return true;
    }
    
    /**
     * 크레딧 차감
     */
    public static function use_credit($user_id, $blog_id = 0) {
        global $wpdb;
        $table = $wpdb->base_prefix . 'ktai_credits';
        
        $current = self::get_credits($user_id);
        if ($current < 1) {
            return false;
        }
        
        // 차감
        $wpdb->query($wpdb->prepare(
            "UPDATE $table SET credits = credits - 1 WHERE user_id = %d",
            $user_id
        ));
        
        // 로그 기록
        $log_table = $wpdb->base_prefix . 'ktai_usage_log';
        $wpdb->insert($log_table, array(
            'user_id' => $user_id,
            'blog_id' => $blog_id,
            'action_type' => 'generate',
            'credits_used' => 1
        ));
        
        return true;
    }
    
    /**
     * 크레딧 설정 (슈퍼관리자 전용)
     */
    public static function set_credits($user_id, $amount) {
        global $wpdb;
        $table = $wpdb->base_prefix . 'ktai_credits';
        
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table WHERE user_id = %d",
            $user_id
        ));
        
        if ($exists) {
            $wpdb->update($table, 
                array('credits' => $amount),
                array('user_id' => $user_id)
            );
        } else {
            $wpdb->insert($table, array(
                'user_id' => $user_id,
                'credits' => $amount,
                'plan_type' => 'admin'
            ));
        }
        
        return true;
    }
}
