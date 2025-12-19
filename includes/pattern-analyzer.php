<?php
if (!defined('ABSPATH')) exit;

/**
 * 기사 패턴 분석기
 */
class KTAI_Pattern_Analyzer {
    
    /**
     * 해당 블로그의 최근 기사 패턴 분석
     */
    public static function analyze_blog_pattern($blog_id, $count = 10) {
        global $wpdb;
        
        // 멀티사이트일 경우 해당 블로그로 전환
        if (is_multisite() && $blog_id) {
            switch_to_blog($blog_id);
        }
        
        // 최근 기사 가져오기
        $posts = get_posts(array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'posts_per_page' => $count,
            'orderby' => 'date',
            'order' => 'DESC'
        ));
        
        $patterns = array(
            'avg_length' => 0,
            'avg_paragraphs' => 0,
            'common_structure' => '',
            'title_style' => '',
            'sample_titles' => array(),
            'sample_intros' => array()
        );
        
        if (empty($posts)) {
            if (is_multisite() && $blog_id) {
                restore_current_blog();
            }
            return self::get_default_pattern();
        }
        
        $total_length = 0;
        $total_paragraphs = 0;
        
        foreach ($posts as $post) {
            $content = wp_strip_all_tags($post->post_content);
            $total_length += mb_strlen($content);
            $total_paragraphs += substr_count($post->post_content, '</p>');
            
            // 샘플 제목 수집 (최대 5개)
            if (count($patterns['sample_titles']) < 5) {
                $patterns['sample_titles'][] = $post->post_title;
            }
            
            // 샘플 도입부 수집 (첫 200자)
            if (count($patterns['sample_intros']) < 3) {
                $intro = mb_substr($content, 0, 200);
                $patterns['sample_intros'][] = $intro;
            }
        }
        
        $post_count = count($posts);
        $patterns['avg_length'] = round($total_length / $post_count);
        $patterns['avg_paragraphs'] = round($total_paragraphs / $post_count);
        
        if (is_multisite() && $blog_id) {
            restore_current_blog();
        }
        
        return $patterns;
    }
    
    /**
     * 기본 패턴 (기사 없을 때)
     */
    public static function get_default_pattern() {
        return array(
            'avg_length' => 1500,
            'avg_paragraphs' => 6,
            'common_structure' => '역피라미드 구조',
            'title_style' => '핵심 키워드 포함',
            'sample_titles' => array(
                '서울시, 2025년 문화예술 지원사업 발표',
                '경기도, 청년 일자리 창출 프로젝트 시작',
                '부산시장, 관광산업 활성화 방안 논의'
            ),
            'sample_intros' => array(
                '서울시가 올해 문화예술 분야에 대한 대규모 지원 계획을 발표했다.',
                '경기도가 청년 실업 문제 해결을 위한 새로운 프로젝트를 시작한다.'
            )
        );
    }
    
    /**
     * AI 프롬프트용 패턴 요약
     */
    public static function get_pattern_summary($blog_id) {
        $pattern = self::analyze_blog_pattern($blog_id);
        
        $summary = "이 언론사의 기사 스타일:\n";
        $summary .= "- 평균 기사 길이: 약 {$pattern['avg_length']}자\n";
        $summary .= "- 평균 문단 수: {$pattern['avg_paragraphs']}개\n";
        $summary .= "- 제목 예시: " . implode(', ', array_slice($pattern['sample_titles'], 0, 3)) . "\n";
        
        if (!empty($pattern['sample_intros'])) {
            $summary .= "- 도입부 예시: " . $pattern['sample_intros'][0] . "...\n";
        }
        
        return $summary;
    }
}
