<?php
if (!defined('ABSPATH')) exit;

/**
 * AI 기사 생성기
 * 내부적으로 Gemini API 사용 (사용자에게 노출 안 됨)
 */
class KTAI_AI_Generator {
    
    // 형님 Gemini API 키 (내부용)
    private static $api_key = 'GEMINI_API_KEY_HERE'; // 나중에 설정
    
    /**
     * 기사 생성
     */
    public static function generate_article($press_release, $blog_id, $blog_name) {
        // 패턴 분석
        $pattern_summary = KTAI_Pattern_Analyzer::get_pattern_summary($blog_id);
        
        // 프롬프트 생성
        $prompt = self::build_prompt($press_release, $pattern_summary, $blog_name);
        
        // Gemini API 호출
        $result = self::call_gemini($prompt);
        
        if (!$result['success']) {
            return $result;
        }
        
        // 결과 파싱
        return self::parse_response($result['content']);
    }
    
    /**
     * 프롬프트 생성 (GPTs 인스트럭션 기반)
     */
    private static function build_prompt($press_release, $pattern_summary, $blog_name) {
        $prompt = <<<PROMPT
당신은 "{$blog_name}" 언론사의 전문 기자입니다. 아래 보도자료를 바탕으로 구글 SEO에 최적화된 뉴스 기사를 작성해주세요.

## 이 언론사 기사 스타일
{$pattern_summary}

## 필수 작성 규칙
1. **5W1H 원칙**: 누가(Who), 언제(When), 어디서(Where), 무엇을(What), 왜(Why), 어떻게(How)를 첫 2문단 내에 포함
2. **최소 1500자 이상** 작성
3. **역피라미드 구조**: 가장 중요한 내용을 먼저 서술
4. **문장 길이**: 한 문장 50자 이내 권장
5. **문단 구성**: 6~8개 문단으로 구성
6. **객관적 톤**: 뉴스 기사답게 객관적으로 작성

## SEO 최적화 규칙
1. 핵심 키워드를 제목과 첫 문단에 포함
2. 메타 설명은 120~155자
3. 슬러그는 영문 소문자와 하이픈으로 구성

## 보도자료 원문
{$press_release}

## 출력 형식 (반드시 이 형식으로)

===TXT 버전===
[제목]
(기사 제목)

[본문]
(기사 본문 1500자 이상)

[SEO 정보]
- 초점 키프레이즈: (핵심 키워드 2-3개)
- SEO 제목: (60자 이내)
- 슬러그: (영문-하이픈-형식)
- 메타 설명: (120-155자)
- 태그: (쉼표로 구분된 5-8개 태그)

===HTML 버전===
(인라인 스타일이 적용된 HTML 코드, 복사해서 바로 사용 가능하도록)

PROMPT;
        
        return $prompt;
    }
    
    /**
     * Gemini API 호출
     */
    private static function call_gemini($prompt) {
        $api_key = self::$api_key;
        
        if ($api_key === 'GEMINI_API_KEY_HERE' || empty($api_key)) {
            // 관리자가 설정한 API 키 사용
            $api_key = get_site_option('ktai_gemini_api_key', '');
        }
        
        if (empty($api_key)) {
            return array(
                'success' => false,
                'error' => 'API 키가 설정되지 않았습니다. 관리자에게 문의하세요.'
            );
        }
        
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=" . $api_key;
        
        $body = array(
            'contents' => array(
                array(
                    'parts' => array(
                        array('text' => $prompt)
                    )
                )
            ),
            'generationConfig' => array(
                'temperature' => 0.7,
                'maxOutputTokens' => 4096
            )
        );
        
        $response = wp_remote_post($url, array(
            'timeout' => 60,
            'headers' => array('Content-Type' => 'application/json'),
            'body' => json_encode($body)
        ));
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error' => $response->get_error_message()
            );
        }
        
        $data = json_decode(wp_remote_retrieve_body($response), true);
        
        if (isset($data['error'])) {
            return array(
                'success' => false,
                'error' => $data['error']['message'] ?? 'API 오류 발생'
            );
        }
        
        $content = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        
        if (empty($content)) {
            return array(
                'success' => false,
                'error' => '기사 생성에 실패했습니다. 다시 시도해주세요.'
            );
        }
        
        return array(
            'success' => true,
            'content' => $content
        );
    }
    
    /**
     * 응답 파싱
     */
    private static function parse_response($content) {
        $txt_version = '';
        $html_version = '';
        
        // TXT 버전 추출
        if (preg_match('/===TXT 버전===(.*?)===HTML 버전===/s', $content, $matches)) {
            $txt_version = trim($matches[1]);
        } elseif (preg_match('/===TXT 버전===(.*?)$/s', $content, $matches)) {
            $txt_version = trim($matches[1]);
        }
        
        // HTML 버전 추출
        if (preg_match('/===HTML 버전===(.*?)$/s', $content, $matches)) {
            $html_version = trim($matches[1]);
            // 마크다운 코드블록 제거
            $html_version = preg_replace('/```html?\s*/i', '', $html_version);
            $html_version = preg_replace('/```\s*$/', '', $html_version);
        }
        
        // 파싱 실패 시 전체 내용 반환
        if (empty($txt_version) && empty($html_version)) {
            $txt_version = $content;
            $html_version = '<div style="line-height:1.8; font-size:16px;">' . nl2br(htmlspecialchars($content)) . '</div>';
        }
        
        return array(
            'success' => true,
            'txt' => $txt_version,
            'html' => $html_version
        );
    }
}
