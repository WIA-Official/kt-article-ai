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
    $blog_name = sanitize_text_field(wp_unslash($_POST['blog_name'] ?? ''));
    $press_release = wp_kses_post(wp_unslash($_POST['press_release'] ?? ''));
    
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
        'txt'  => $result['txt'],
        'html' => $result['html'],
        'meta' => $result['meta'] ?? array(),
        'remaining_credits' => $remaining_credits
    ));
}

/**
 * HWP 파일 → 텍스트 + 임베디드 이미지 추출
 * - hwp5txt: 본문 텍스트
 * - olefile (python): BinData 스트림에서 JPG/PNG 추출 (gzip 압축 해제)
 * 이미지는 본사 송출 시점까지 임시 디렉토리에 보관, 송출 후 자동 삭제
 */
add_action('wp_ajax_ktai_extract_hwp', 'ktai_extract_hwp_handler');
function ktai_extract_hwp_handler() {
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_nonce')) {
        wp_send_json_error(array('message' => '보안 검증 실패'));
    }
    if (!is_user_logged_in()) wp_send_json_error(array('message'=>'로그인 필요'));
    if (empty($_FILES['hwp']['tmp_name']) || !is_uploaded_file($_FILES['hwp']['tmp_name'])) {
        wp_send_json_error(array('message' => 'HWP 파일이 없습니다.'));
    }
    $tmp = $_FILES['hwp']['tmp_name'];
    $name = $_FILES['hwp']['name'] ?? 'upload.hwp';

    // 텍스트 추출
    $text_cmd = '/usr/bin/python3 -c "from hwp5.hwp5txt import main; import sys; sys.argv=[\'hwp5txt\', ' . escapeshellarg($tmp) . ']; main()" 2>/dev/null';
    $text = shell_exec($text_cmd);
    $text = trim((string)$text);
    if (mb_strlen($text) < 30) {
        wp_send_json_error(array('message' => 'HWP 본문 추출 실패. 손상된 파일일 수 있습니다.'));
    }

    // 이미지 추출 → 사용자별 임시 폴더 (송출 후 자동 청소)
    $uid = get_current_user_id();
    $session = 'hwp_' . $uid . '_' . wp_generate_password(8, false);
    $img_dir = sys_get_temp_dir() . '/' . $session;
    @mkdir($img_dir, 0755, true);

    $py = <<<PY
import olefile, os, zlib, json, sys
out = '{$img_dir}'
ole = olefile.OleFileIO(r'{$tmp}')
results = []
for entry in ole.listdir(streams=True):
    if entry[0] == 'BinData':
        sname = '/'.join(entry)
        data = ole.openstream(sname).read()
        try: data = zlib.decompress(data, -15)
        except Exception: pass
        ext = '.bin'
        if data[:8] == b'\\x89PNG\\r\\n\\x1a\\n': ext = '.png'
        elif data[:3] == b'\\xff\\xd8\\xff': ext = '.jpg'
        elif data[:6] in (b'GIF87a', b'GIF89a'): ext = '.gif'
        if ext == '.bin' or len(data) < 50000: continue  # skip icons (50KB threshold)
        fname = entry[-1].split('.')[0] + ext
        with open(os.path.join(out, fname), 'wb') as f: f.write(data)
        results.append({'name': fname, 'size': len(data)})
print(json.dumps(results))
PY;
    $py_file = $img_dir . '/_extract.py';
    file_put_contents($py_file, $py);
    $img_json = shell_exec('/usr/bin/python3 ' . escapeshellarg($py_file) . ' 2>/dev/null');
    @unlink($py_file);
    $img_list = json_decode(trim((string)$img_json), true) ?: array();

    // 추출된 이미지에 다운로드 가능 URL 부여 (관리자만 접근, 임시 endpoint)
    $images = array();
    foreach (array_slice($img_list, 0, 8) as $i => $im) {
        $token = wp_generate_password(16, false);
        set_transient('ktai_hwpimg_' . $token, $img_dir . '/' . $im['name'], 1800); // 30분
        $images[] = array(
            'preview' => admin_url('admin-ajax.php?action=ktai_hwp_img&token=' . $token),
            'session' => $session,
            'filename' => $im['name'],
            'token' => $token,
            'size' => $im['size'],
        );
    }

    wp_send_json_success(array(
        'text' => $text,
        'text_length' => mb_strlen($text),
        'images' => $images,
        'session' => $session,
    ));
}

/**
 * HWP 추출 이미지 미리보기 endpoint (token 기반, 30분 만료)
 */
add_action('wp_ajax_ktai_hwp_img', function() {
    $token = sanitize_text_field($_GET['token'] ?? '');
    $path  = get_transient('ktai_hwpimg_' . $token);
    if (!$path || !file_exists($path)) { status_header(404); exit; }
    $mime = mime_content_type($path);
    header('Content-Type: ' . $mime);
    header('Cache-Control: private, max-age=600');
    readfile($path);
    exit;
});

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
