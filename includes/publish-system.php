<?php
if (!defined('ABSPATH')) exit;

/**
 * 본사(thekorean.today) 기사 송출 시스템
 * - 지부장이 자신의 본사 admin ID/PW를 WP 프로필에 저장 (AES 암호화)
 * - 송출 시 본인 계정으로 로그인 → 본인 글쓴이로 게재
 */
class KTAI_Publish_System {

    const ADMIN_BASE = 'http://thekorean.today/admin';
    const META_ID    = 'ktai_kt_admin_id';
    const META_PWD   = 'ktai_kt_admin_pwd_enc';
    const META_NAME  = 'ktai_kt_report_name';
    const META_MAIL  = 'ktai_kt_report_mail';
    // 공용 fallback (사용자 자격 미설정 시)
    const OPT_SHARED_ID   = 'ktai_kt_shared_admin_id';
    const OPT_SHARED_PWD  = 'ktai_kt_shared_admin_pwd_enc';
    const OPT_SHARED_NAME = 'ktai_kt_shared_report_name';
    const OPT_SHARED_MAIL = 'ktai_kt_shared_report_mail';

    /** AES-256-CBC 암호화 (AUTH_KEY 기반) */
    private static function enc_key() {
        return hash('sha256', AUTH_KEY . AUTH_SALT, true);
    }
    public static function encrypt($plain) {
        if ($plain === '') return '';
        $iv = openssl_random_pseudo_bytes(16);
        $ct = openssl_encrypt($plain, 'AES-256-CBC', self::enc_key(), OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $ct);
    }
    public static function decrypt($cipher) {
        if (empty($cipher)) return '';
        $raw = base64_decode($cipher);
        if (strlen($raw) < 17) return '';
        $iv = substr($raw, 0, 16);
        $ct = substr($raw, 16);
        $pt = openssl_decrypt($ct, 'AES-256-CBC', self::enc_key(), OPENSSL_RAW_DATA, $iv);
        return $pt === false ? '' : $pt;
    }

    /** 공용 admin 자격 — 네트워크 공통(sitemeta) → main blog(blog_id=1) 옵션 순으로 fallback
     *  멀티사이트의 sub-site에서 호출되어도 main에 저장된 shared admin을 찾도록 보강 */
    public static function get_shared_credentials() {
        $get = function($key, $default = '') {
            // 1) 네트워크 sitemeta
            $val = get_site_option($key, '');
            if (!empty($val)) return $val;
            // 2) main blog(blog_id=1) 옵션 fallback
            if (is_multisite() && get_current_blog_id() !== 1) {
                switch_to_blog(1);
                $val = get_option($key, $default);
                restore_current_blog();
                if (!empty($val)) return $val;
            }
            // 3) 현재 사이트 옵션
            return get_option($key, $default);
        };
        $id = $get(self::OPT_SHARED_ID);
        $pwd_enc = $get(self::OPT_SHARED_PWD);
        if (empty($id) || empty($pwd_enc)) return null;
        return array(
            'id'   => $id,
            'pwd'  => self::decrypt($pwd_enc),
            'name' => $get(self::OPT_SHARED_NAME, '코리안투데이 편집국'),
            'mail' => $get(self::OPT_SHARED_MAIL, 'global@thekoreantoday.com'),
            'shared' => true,
        );
    }

    public static function get_credentials($user_id) {
        $user_cred = array(
            'id'   => get_user_meta($user_id, self::META_ID, true),
            'pwd'  => self::decrypt(get_user_meta($user_id, self::META_PWD, true)),
            'name' => get_user_meta($user_id, self::META_NAME, true),
            'mail' => get_user_meta($user_id, self::META_MAIL, true),
        );
        // 사용자 개인 자격이 완전하면 그것 사용
        if (!empty($user_cred['id']) && !empty($user_cred['pwd']) && !empty($user_cred['name'])) {
            $user_cred['shared'] = false;
            return $user_cred;
        }
        // 아니면 공용 fallback
        $shared = self::get_shared_credentials();
        if ($shared !== null && !empty($shared['pwd'])) {
            return $shared;
        }
        // 둘 다 없으면 빈 user 자격 반환 (기존 동작 유지)
        return $user_cred;
    }

    public static function has_credentials($user_id) {
        $c = self::get_credentials($user_id);
        return !empty($c['id']) && !empty($c['pwd']) && !empty($c['name']);
    }

    /**
     * 본사 이미지 서버에 업로드 (우리 서버 0초 보관)
     * @param array $cookies 로그인 쿠키
     * @param string $tmp_path 임시 파일 경로 (PHP $_FILES['x']['tmp_name'])
     * @param string $orig_name 원본 파일명
     * @param string $caption 사진 설명
     * @return string|false 업로드된 본사 이미지 URL, 실패 시 false
     */
    public static function upload_image_to_kt($cookies, $tmp_path, $orig_name, $caption = '') {
        if (!file_exists($tmp_path)) return false;

        $boundary = wp_generate_password(24, false);
        $body = '';
        // watermark=2 + 위치 하단우측(인물 안 가리는 신문 표준)
        foreach (array(
            'd_mode' => 'jq_img_upload',
            'ptitle' => $caption,
            'watermark' => '2',
            'watermark_pos' => '하단우측',
            'img_po' => '',
        ) as $k => $v) {
            $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
        }
        $mime = mime_content_type($tmp_path) ?: 'image/jpeg';
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"u_file\"; filename=\"" . basename($orig_name) . "\"\r\nContent-Type: {$mime}\r\n\r\n";
        $body .= file_get_contents($tmp_path) . "\r\n--{$boundary}--\r\n";

        $cookie_header = '';
        foreach ($cookies as $c) $cookie_header .= $c->name . '=' . $c->value . '; ';

        $ch = curl_init('http://thekorean.today/imgdata/ins_photo_exe_a.php');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => array(
                'Content-Type: multipart/form-data; boundary=' . $boundary,
                'Cookie: ' . trim($cookie_header),
                'Referer: http://thekorean.today/admin/news_write.html',
            ),
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_TIMEOUT => 60,
        ));
        $resp = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http !== 200 || empty($resp)) return false;

        // 응답에서 src='http://www.thekorean.today/imgdata/...png' 추출
        if (preg_match("/<img[^>]+src='(http:[^']+\\/imgdata\\/[^']+)'/", $resp, $m)) {
            return $m[1];
        }
        if (preg_match("/insert_img\\('([^']+)'/", $resp, $m)) {
            return $m[1];
        }
        return false;
    }

    /**
     * Vision API: 캡션 + 워터마크 안전 위치 동시 분석 (1회 호출, gpt-4o-mini)
     * @return array ['caption' => '', 'wm_pos' => '하단우측']
     */
    public static function vision_analyze($image_path, $context = '') {
        $default = array('caption' => '', 'wm_pos' => '하단우측');
        if (!file_exists($image_path)) return $default;
        $api_key = get_site_option('ktai_gemini_api_key', '');
        if (empty($api_key)) return $default;

        $mime = mime_content_type($image_path);
        $b64 = base64_encode(file_get_contents($image_path));

        $sys = '당신은 코리안투데이(The Korean Today) 편집국 부장입니다. 사진을 분석해 두 가지를 결정합니다. ' .
               '① 신문 데스크 톤 캡션(20~50자, 사람·장소·행위·상황 객관 묘사, 종결: 있다/하다/했다/모습, 마침표·따옴표 없이) ' .
               '② 워터마크가 인물·핵심 피사체를 가리지 않을 안전 위치를 다음 6개 중 1개 선택: 하단우측, 하단좌측, 하단중앙, 상단우측, 상단좌측, 사진중앙. ' .
               '인물·얼굴·로고가 우측이면 "하단좌측", 좌측이면 "하단우측", 중앙·전체 풍경이면 "하단우측"(신문 표준). 응답은 JSON만: {"caption":"...","wm_pos":"..."}';
        $user_text = $context ? "기사 맥락: {$context}\n\n사진 분석 결과 JSON 형식으로." : "사진 분석 결과 JSON 형식으로.";

        $body = array(
            'model' => 'claude-sonnet-5',
            'max_tokens' => 200,
            'thinking' => array('type' => 'disabled'),
            'system' => $sys,
            'messages' => array(
                array('role' => 'user', 'content' => array(
                    array('type' => 'image', 'source' => array(
                        'type' => 'base64', 'media_type' => $mime, 'data' => $b64,
                    )),
                    array('type' => 'text', 'text' => $user_text),
                )),
            ),
        );

        $r = wp_remote_post('https://api.anthropic.com/v1/messages', array(
            'timeout' => 45,
            'headers' => array(
                'x-api-key'         => $api_key,
                'anthropic-version' => '2023-06-01',
                'Content-Type'      => 'application/json',
            ),
            'body' => wp_json_encode($body),
        ));
        if (is_wp_error($r)) return $default;
        $d = json_decode(wp_remote_retrieve_body($r), true);
        $raw = '';   // text 블록을 모두 이어 붙인다 — 첫 블록이 thinking 일 수 있음 (2026-10-23)
        foreach (($d['content'] ?? array()) as $blk) {
            if (($blk['type'] ?? '') === 'text') $raw .= ($blk['text'] ?? '');
        }
        $j = json_decode(trim($raw), true);
        if (!is_array($j)) return $default;

        $valid_pos = array('하단우측','하단좌측','하단중앙','상단우측','상단좌측','사진중앙');
        $wm = isset($j['wm_pos']) && in_array($j['wm_pos'], $valid_pos, true) ? $j['wm_pos'] : '하단우측';
        $cap = trim((string)($j['caption'] ?? ''), " \t\n\r.\"'“”‘’");
        return array('caption' => $cap, 'wm_pos' => $wm);
    }

    /**
     * 하위 호환: vision_caption은 vision_analyze로 위임
     */
    public static function vision_caption($image_path, $context = '') {
        $a = self::vision_analyze($image_path, $context);
        return $a['caption'];
    }

    /**
     * 본문에서 [IMG#_PLACEHOLDER] 마커를 실제 사진으로 치환
     * $images: array of ['url'=>'', 'caption'=>'']
     * 사진 없는 마커는 제거
     * © 표기는 기자 이름 우선, 없으면 지부명
     */
    public static function inject_images($html, $images, $reporter_name = '코리안투데이') {
        for ($i = 1; $i <= 9; $i++) {
            $marker = '[IMG' . $i . '_PLACEHOLDER]';
            if (isset($images[$i - 1]) && !empty($images[$i - 1]['url'])) {
                $img = $images[$i - 1];
                // 빈 캡션 fallback도 매뉴얼 표준 형식 유지
                $cap_text = !empty($img['caption']) ? $img['caption'] : '본문 관련 사진';
                $cap = '[코리안투데이] ' . $cap_text . ' © ' . $reporter_name;
                // 매뉴얼: 좌측 정렬 + 1em 들여쓰기 + 사진 밑 6px + 사진 위/아래 한 줄 띄기
                $replacement = '<p>&nbsp;</p>'
                    . '<div style="text-align:left;margin:8px 0;">'
                    . '<img src="' . esc_url($img['url']) . '" alt="" style="max-width:100%;height:auto;display:block;"/>'
                    . '<div style="margin-top:6px;padding-left:1em;color:#666;font-size:13px;line-height:1.5;text-align:left;">' . esc_html($cap) . '</div>'
                    . '</div>'
                    . '<p>&nbsp;</p>';
                // 마커가 <p> 안에 들어 있으면 그 <p>를 통째로 교체
                $patternP = '#<p[^>]*>\s*' . preg_quote($marker, '#') . '\s*</p>#u';
                if (preg_match($patternP, $html)) {
                    $html = preg_replace($patternP, $replacement, $html);
                } else {
                    $html = str_replace($marker, $replacement, $html);
                }
            } else {
                $html = preg_replace('#<p[^>]*>\s*' . preg_quote($marker, '#') . '\s*</p>#u', '', $html);
                $html = str_replace($marker, '', $html);
            }
        }
        return $html;
    }

    /**
     * 단락 사이 한 줄 띄우기 (매뉴얼 표준)
     * </p><p> 사이, 이미지 div / table 앞뒤에 빈 단락 삽입
     * 이미 빈 단락(<p>&nbsp;</p>, <p> </p>, <p></p>)이 있으면 중복 삽입 안 함
     */
    public static function add_paragraph_spacing($html) {
        $blank = '<p>&nbsp;</p>';
        // 이미 삽입된 패턴 임시 보호
        $html = preg_replace('#<p>\s*(&nbsp;|&\#160;)?\s*</p>#iu', '___BLANK_P___', $html);

        // </p><p> 사이
        $html = preg_replace('#</p>\s*<p#u', '</p>' . $blank . '<p', $html);
        // </p><div, </div><p
        $html = preg_replace('#</p>\s*<div#u', '</p>' . $blank . '<div', $html);
        $html = preg_replace('#</div>\s*<p#u', '</div>' . $blank . '<p', $html);
        // </p><table, </table><p
        $html = preg_replace('#</p>\s*<table#u', '</p>' . $blank . '<table', $html);
        $html = preg_replace('#</table>\s*<p#u', '</table>' . $blank . '<p', $html);

        // 보호한 빈 단락 복원
        $html = str_replace('___BLANK_P___', $blank, $html);
        // 빈 단락이 연속해서 두 번 이상 박혔으면 하나로
        $html = preg_replace('#(<p>&nbsp;</p>\s*){2,}#u', $blank, $html);
        return $html;
    }

    /**
     * 본사 admin 로그인 → 쿠키 반환
     */
    public static function login($cred) {
        $r = wp_remote_post(self::ADMIN_BASE . '/alogin.php', array(
            'timeout' => 30,
            'body'    => array(
                'admin_user_id'     => $cred['id'],
                'admin_user_passwd' => $cred['pwd'],
            ),
        ));
        if (is_wp_error($r)) {
            error_log('[KTAI login] HTTP error: ' . $r->get_error_message());
            return new WP_Error('login_err', $r->get_error_message());
        }
        $body    = wp_remote_retrieve_body($r);
        $cookies = wp_remote_retrieve_cookies($r);
        if (stripos($body, '잘못') !== false || stripos($body, '패스워드') !== false || stripos($body, '실패') !== false) {
            error_log('[KTAI login] credentials rejected for id=' . $cred['id']);
            return new WP_Error('login_fail', '본사 로그인 실패: ID 또는 비밀번호가 틀립니다.');
        }
        // 인증 쿠키가 하나도 없으면 로그인 미성공으로 간주
        if (empty($cookies)) {
            error_log('[KTAI login] no cookies returned for id=' . $cred['id'] . ' resp=' . mb_substr(trim(strip_tags($body)), 0, 200));
            return new WP_Error('login_fail', '본사 로그인 응답에 세션 쿠키가 없습니다. ID/PW 확인 또는 본사 측 admin 페이지 점검 필요.');
        }
        return $cookies;
    }

    /**
     * 본사에 기사 송출 (이미지 포함)
     * @param array $files_to_upload [['tmp_name'=>'', 'name'=>'', 'caption'=>''], ...]  (각 슬롯 1~4)
     * @return array ['success'=>bool, 'url'=>'', 'error'=>'', 'vision_used'=>0]
     */
    public static function publish($user_id, $title, $body_html, $section = 'sc15:사회', $section2 = '', $stitle = '', $keyword = '', $files_to_upload = array(), $hwp_imgs = array(), $hold_mode = true, $report_name_override = '') {
        $cred = self::get_credentials($user_id);
        if (empty($cred['id']) || empty($cred['pwd'])) {
            return array('success' => false, 'error' => '본사 계정이 설정되지 않았습니다. 프로필에서 먼저 설정해주세요.');
        }

        // 1. 본사 로그인
        $cookies = self::login($cred);
        if (is_wp_error($cookies)) {
            return array('success' => false, 'error' => $cookies->get_error_message());
        }

        // 1.5. 이미지를 본사 서버로 업로드 → URL 받기 → body의 [IMG#] 마커 치환
        // 작성자 override (예: 브랜드 대상은 시상별 심의위원회 명의로 표기)
        $reporter = $report_name_override !== '' ? $report_name_override : ($cred['name'] ?: '코리안투데이');
        $images = array();
        $vision_used = 0;
        for ($i = 1; $i <= 8; $i++) {
            $slot = $files_to_upload[$i - 1] ?? null;
            if ($slot && !empty($slot['tmp_name']) && file_exists($slot['tmp_name'])) {
                // 캡션 빈 칸이면 Vision API
                $caption = $slot['caption'] ?? '';
                if ($caption === '') {
                    $caption = self::vision_caption($slot['tmp_name'], $title);
                    if ($caption !== '') $vision_used++;
                }
                // 본사 서버에 업로드
                $kt_url = self::upload_image_to_kt($cookies, $slot['tmp_name'], $slot['name'] ?? "img{$i}.jpg", $caption);
                if ($kt_url) {
                    $images[] = array('url' => $kt_url, 'caption' => $caption);
                } else {
                    $images[] = array('url' => '', 'caption' => '');
                }
            } else {
                $images[] = array('url' => '', 'caption' => '');
            }
        }
        $body_html = self::inject_images($body_html, $images, $reporter);
        $body_html = self::add_paragraph_spacing($body_html);

        // 2. 기사 POST
        // 보류 모드(hold_mode=true): news_level=1 → 본사 「보류기사 목록」에 들어가
        //   인간 검수 후 정식 게재. 즉시 공개 X. (자정작용)
        // 일반 모드: news_level=0 → 즉시 공개.
        $now = current_time('timestamp');
        $post_body = array(
            'mode'           => 'write',
            'report_name'    => $report_name_override !== '' ? $report_name_override : ($cred['name'] ?: '기자'),
            'id'             => $cred['id'],
            'mail'           => $cred['mail'] ?: 'global@thekoreantoday.com',
            'title'          => $title,
            'stitle'         => $stitle,
            'keyword'        => $keyword,
            'section'        => $section,
            'section2'       => $section2,
            'section_k2'     => $section2,  // 본사 폼이 section_k2도 받음 — 같은 값 동시 전송으로 안전 매핑
            'body'           => $body_html,
            'w_y'            => date('Y', $now),
            'w_m'            => date('m', $now),
            'w_d'            => date('d', $now),
            'w_H'            => date('H', $now),
            'w_i'            => date('i', $now),
            'mainimg_onoff'  => '2',
            'onoff'          => 'yes',
            'news_level'     => '1',
        );
        // 주의: $hold_mode 매개변수는 시그니처 호환을 위해 유지하되, 본사 ins_news_input_exe.php에는
        // 글 등록 시점 "보류 모드"가 존재하지 않음을 검증함 (pay_uid·imgposition·news_level 모두 시도 — 모두 정식 게재).
        // 본사 보류글은 별도 admin 액션의 결과물 — 우리 측 워크플로우의 검수 게이트(article_draft 검토 후 송출)로 자정작용 운영.
        $r2 = wp_remote_post(self::ADMIN_BASE . '/php_bin/ins_news_input_exe.php', array(
            'timeout' => 300,
            'cookies' => $cookies,
            'body'    => $post_body,
        ));
        if (is_wp_error($r2)) {
            error_log('[KTAI publish] HTTP error: ' . $r2->get_error_message());
            return array('success' => false, 'error' => '송출 실패(HTTP): ' . $r2->get_error_message());
        }
        $resp = wp_remote_retrieve_body($r2);
        $http2 = wp_remote_retrieve_response_code($r2);

        // 성공 판정 강화: news_list.html로의 location 이동만 진짜 성공으로 인정
        // (이전: 'news_list' 부분문자열만 검사 → 로그인 페이지의 사이드바 링크에도 매칭되어 false-positive)
        $is_success = (stripos($resp, "location.href='../news_list.html'") !== false
                    || stripos($resp, 'location.href="../news_list.html"') !== false
                    || stripos($resp, 'location.replace(\'../news_list') !== false
                    || stripos($resp, 'location.replace("../news_list') !== false);

        if (!$is_success) {
            // 응답 본문 일부를 로그에 남겨 원인 파악
            error_log('[KTAI publish] FAIL http=' . $http2 . ' user=' . $user_id . ' title=' . mb_substr($title, 0, 40) . ' resp=' . mb_substr(trim(strip_tags($resp)), 0, 400));
            // 본사 alert(...) 메시지 추출
            $err = '본사 응답 오류 (HTTP ' . $http2 . ')';
            if (preg_match("/alert\\(\\s*['\"](.+?)['\"]\\s*\\)/u", $resp, $am)) {
                $err = trim($am[1]);
            } else {
                // 로그인 페이지로 리디렉트되었을 가능성
                if (stripos($resp, 'alogin') !== false || stripos($resp, 'admin_user_id') !== false) {
                    $err = '본사 로그인 세션 만료 또는 ID/PW 불일치 — 프로필에서 본사 admin ID/PW 재설정 필요';
                } else {
                    $err .= ' | 응답 미리보기: ' . mb_substr(trim(strip_tags($resp)), 0, 200);
                }
            }
            return array('success' => false, 'error' => $err);
        }

        // 최신 글 uid 조회 (방금 등록된 본인 글)
        $uid = '';
        $list_r = wp_remote_get(self::ADMIN_BASE . '/news_list.html?page_num_list=10', array(
            'timeout' => 20, 'cookies' => $cookies,
        ));
        if (!is_wp_error($list_r)) {
            $list_html = wp_remote_retrieve_body($list_r);
            // 목록 페이지에 잘못된 UTF-8 바이트가 섞여 있으면 /u 정규식이 통째로 실패(0매치)해
            // uid를 못 찾고 보류 전환이 스킵될 수 있음 — 매치 전에 깨진 바이트 제거
            $list_html = @iconv('UTF-8', 'UTF-8//IGNORE', $list_html);
            // 같은 제목의 첫 매치 uid 찾기
            $title_norm = preg_replace('/\s+/', '', $title);
            if ($list_html && preg_match_all('/news_modify\.php\?uid=(\d+)[^>]*>\s*([^<]+)</u', $list_html, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $row) {
                    if (strpos(preg_replace('/\s+/', '', $row[2]), $title_norm) !== false) {
                        $uid = $row[1]; break;
                    }
                }
            }
        }

        // 보류 모드 — 등록 직후 news_level.php 토글 (정식→보류).
        // 본사 도움말 원문: 「기사별 상태 [등록]을 클릭하시면 기사를 보류상태로 전환」.
        // n_v는 「현재 onoff 값」 — 새 등록글은 onoff=1(정식)이므로 n_v=1로 호출 → 토글되어 보류로 전환.
        // 응답: 200 + alert("보류 기사로 이동 되었습니다.") + redirect.
        $hold_applied = false;
        if ($hold_mode && !empty($uid)) {
            $toggle_url = self::ADMIN_BASE . '/news_level.php?'
                . http_build_query(['uid' => $uid, 'm' => 'onoff', 'n_v' => '1', 'page' => '1']);
            $tr = wp_remote_get($toggle_url, array(
                'timeout' => 15,
                'cookies' => $cookies,
                'redirection' => 0,
                'headers' => array(
                    'Referer'    => self::ADMIN_BASE . '/news_list.html',
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                ),
            ));
            if (!is_wp_error($tr)) {
                $tbody = wp_remote_retrieve_body($tr);
                $thttp = wp_remote_retrieve_response_code($tr);
                // alert 본문에서 "보류 기사로 이동" 키워드로 토글 성공 검증
                $hold_applied = (stripos($tbody, '보류 기사로 이동') !== false)
                              || (stripos($tbody, '보류기사로 이동') !== false);
                error_log('[KTAI publish] hold toggle uid=' . $uid . ' http=' . $thttp
                    . ' applied=' . ($hold_applied ? 'YES' : 'NO')
                    . ' body=' . mb_substr(trim(strip_tags($tbody)), 0, 150));
            } else {
                error_log('[KTAI publish] hold toggle FAIL uid=' . $uid . ' err=' . $tr->get_error_message());
            }
        }

        return array(
            'success'     => true,
            'url'         => $uid ? "http://thekorean.today/{$uid}" : 'http://thekorean.today/admin/news_list.html',
            'uid'         => $uid,
            'vision_used' => $vision_used,
            'images_uploaded' => count(array_filter($images, fn($im) => !empty($im['url']))),
            'hold_mode'   => (bool)$hold_mode,
            'hold_applied'=> (bool)($hold_mode && !empty($hold_applied)),
        );
    }
}

/* ─────────────────────────────────────────────────────────
 * 사용자 프로필에 본사 계정 입력 필드 추가
 * ───────────────────────────────────────────────────────── */
function ktai_user_profile_fields($user) {
    $id   = get_user_meta($user->ID, KTAI_Publish_System::META_ID, true);
    $name = get_user_meta($user->ID, KTAI_Publish_System::META_NAME, true);
    $mail = get_user_meta($user->ID, KTAI_Publish_System::META_MAIL, true);
    $has_pwd = (bool) get_user_meta($user->ID, KTAI_Publish_System::META_PWD, true);
    ?>
    <h2>📰 본사(thekorean.today) 송출 계정</h2>
    <p style="color:#666;">AI 기사생성 → 본사 자동 송출 시 사용됩니다. 비밀번호는 AES 암호화되어 저장됩니다.</p>
    <table class="form-table">
        <tr>
            <th><label for="ktai_kt_admin_id">본사 admin 아이디</label></th>
            <td><input type="text" name="ktai_kt_admin_id" id="ktai_kt_admin_id" value="<?php echo esc_attr($id); ?>" class="regular-text" placeholder="예: hong1234" /></td>
        </tr>
        <tr>
            <th><label for="ktai_kt_admin_pwd">본사 admin 비밀번호</label></th>
            <td>
                <input type="password" name="ktai_kt_admin_pwd" id="ktai_kt_admin_pwd" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $has_pwd ? '저장됨 (변경하려면 다시 입력)' : '비밀번호 입력'; ?>" />
                <?php if ($has_pwd): ?><span style="color:#27ae60;">✅ 저장됨</span><?php endif; ?>
            </td>
        </tr>
        <tr>
            <th><label for="ktai_kt_report_name">글쓴이 표시 이름</label></th>
            <td><input type="text" name="ktai_kt_report_name" id="ktai_kt_report_name" value="<?php echo esc_attr($name); ?>" class="regular-text" placeholder="예: 홍길동 기자" /></td>
        </tr>
        <tr>
            <th><label for="ktai_kt_report_mail">글쓴이 이메일</label></th>
            <td><input type="email" name="ktai_kt_report_mail" id="ktai_kt_report_mail" value="<?php echo esc_attr($mail); ?>" class="regular-text" /></td>
        </tr>
    </table>
    <?php
}
add_action('show_user_profile', 'ktai_user_profile_fields');
add_action('edit_user_profile', 'ktai_user_profile_fields');

function ktai_user_profile_save($user_id) {
    if (!current_user_can('edit_user', $user_id)) return;

    if (isset($_POST['ktai_kt_admin_id'])) {
        update_user_meta($user_id, KTAI_Publish_System::META_ID, sanitize_text_field(wp_unslash($_POST['ktai_kt_admin_id'])));
    }
    if (!empty($_POST['ktai_kt_admin_pwd'])) {
        $enc = KTAI_Publish_System::encrypt(wp_unslash($_POST['ktai_kt_admin_pwd']));
        update_user_meta($user_id, KTAI_Publish_System::META_PWD, $enc);
    }
    if (isset($_POST['ktai_kt_report_name'])) {
        update_user_meta($user_id, KTAI_Publish_System::META_NAME, sanitize_text_field(wp_unslash($_POST['ktai_kt_report_name'])));
    }
    if (isset($_POST['ktai_kt_report_mail'])) {
        update_user_meta($user_id, KTAI_Publish_System::META_MAIL, sanitize_email(wp_unslash($_POST['ktai_kt_report_mail'])));
    }
}
add_action('personal_options_update', 'ktai_user_profile_save');
add_action('edit_user_profile_update', 'ktai_user_profile_save');

/* ─────────────────────────────────────────────────────────
 * AJAX: 송출 전 자격 확인
 * ───────────────────────────────────────────────────────── */
add_action('wp_ajax_ktai_check_kt_creds', function() {
    if (!is_user_logged_in()) wp_send_json_error(array('message'=>'로그인 필요'));
    $uid = get_current_user_id();
    if (KTAI_Publish_System::has_credentials($uid)) {
        wp_send_json_success(array('ready' => true));
    }
    wp_send_json_success(array(
        'ready' => false,
        'profile_url' => admin_url('profile.php') . '#ktai_kt_admin_id',
    ));
});

/* ─────────────────────────────────────────────────────────
 * AJAX: 본사로 송출
 * ───────────────────────────────────────────────────────── */
add_action('wp_ajax_ktai_publish_to_kt', function() {
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_nonce')) {
        wp_send_json_error(array('message' => '보안 검증 실패'));
    }
    if (!is_user_logged_in()) wp_send_json_error(array('message'=>'로그인 필요'));

    // WP가 $_POST에 자동 add_slashes — wp_unslash로 역슬래시 제거 (한글 폰트에서 \가 ₩로 렌더링되는 버그 방지)
    $title    = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
    $stitle   = sanitize_text_field(wp_unslash($_POST['stitle'] ?? ''));
    $html     = wp_kses_post(wp_unslash($_POST['html'] ?? ''));
    $section  = sanitize_text_field(wp_unslash($_POST['section'] ?? 'sc15:사회'));
    $section2 = sanitize_text_field(wp_unslash($_POST['section2'] ?? ''));
    $keyword  = sanitize_text_field(wp_unslash($_POST['keyword'] ?? ''));

    // 칼럼 카테고리: section2가 비어있고 기자명에 "칼럼니스트"가 있으면 그걸 사용
    if ($section === 'sc319:칼럼' && $section2 === '') {
        $cred_tmp = KTAI_Publish_System::get_credentials(get_current_user_id());
        if (!empty($cred_tmp['name'])) {
            $name_only = preg_replace('/\s*(기자|칼럼니스트)\s*$/u', '', $cred_tmp['name']);
            $section2 = $name_only . ' 칼럼니스트';
        }
    }

    if (empty($title) || mb_strlen($html) < 100) {
        wp_send_json_error(array('message' => '제목과 본문(100자 이상)을 확인해주세요.'));
    }

    // 사진은 우리 WP 서버에 절대 저장하지 않음
    // - 사용자가 직접 업로드한 사진: $_FILES['image{N}'] 우선
    // - 비어있으면 HWP에서 추출된 이미지(transient 토큰)로 채움
    $files_to_upload = array();
    for ($i = 1; $i <= 8; $i++) {
        $file_key = 'image' . $i;
        $cap_key  = 'image' . $i . '_caption';
        $hwp_tok  = sanitize_text_field(wp_unslash($_POST['hwp_img_token_' . $i] ?? ''));

        if (!empty($_FILES[$file_key]['tmp_name']) && is_uploaded_file($_FILES[$file_key]['tmp_name'])) {
            $files_to_upload[] = array(
                'tmp_name' => $_FILES[$file_key]['tmp_name'],
                'name'     => $_FILES[$file_key]['name'] ?? "img{$i}.jpg",
                'caption'  => sanitize_text_field(wp_unslash($_POST[$cap_key] ?? '')),
            );
        } elseif ($hwp_tok && ($hwp_path = get_transient('ktai_hwpimg_' . $hwp_tok)) && file_exists($hwp_path)) {
            $files_to_upload[] = array(
                'tmp_name' => $hwp_path,
                'name'     => basename($hwp_path),
                'caption'  => '',  // Vision API가 자동 생성
            );
        } else {
            $files_to_upload[] = null;
        }
    }

    $result = KTAI_Publish_System::publish(
        get_current_user_id(), $title, $html, $section, $section2, $stitle, $keyword, $files_to_upload
    );

    // HWP 추출 임시 이미지 청소
    for ($i = 1; $i <= 8; $i++) {
        $tok = sanitize_text_field($_POST['hwp_img_token_' . $i] ?? '');
        if ($tok) {
            $p = get_transient('ktai_hwpimg_' . $tok);
            if ($p && file_exists($p)) @unlink($p);
            delete_transient('ktai_hwpimg_' . $tok);
            // 빈 디렉토리도 정리
            $d = dirname($p);
            if (is_dir($d) && count(scandir($d)) <= 2) @rmdir($d);
        }
    }

    if (!$result['success']) {
        wp_send_json_error(array('message' => $result['error']));
    }
    wp_send_json_success($result);
});
