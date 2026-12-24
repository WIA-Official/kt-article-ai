<?php
/**
 * 브랜드대상 기사 송출 꾸러미 (2026-10-28 형: 「송출할 때 상장형 이미지 2개·설명문·상패(있으면)·엠블럼이 자동으로 들어가게」)
 *
 *  [송출] → 대기열(ktai_article.publish.status=queued) → 워커(/home/ubuntu/scripts/kt-ba-cli-worker.php, ubuntu, 매분)가
 *   ① 상장(흰색 — 생성기 키 back) ② 수상 카드(빨강 — 생성기 키 front)  ※ 신청 접수에서 이미 만들어 둔 것
 *   ③ 크리스탈 상패 — 결제 55만 원 이상(신청 접수 화면의 상패 등급 규칙)일 때만, awards…/crystal/render.html 을 헤드리스로 찍음(kt-crystal-capture.js)
 *   ④ 리본 엠블럼(대상별 /var/www/html/brandawrds/…_ribon.png) — 본문 맨 아래 + 메인사진
 *   를 새 사이트(smilestory → 전환 뒤 www.thekorean.today) 보도자료 API 로 올리고, 시상별 심의위원회 명의 보류기사로 넣는다.
 *   설명문: 「[코리안투데이] {브랜드}, {연도} {대상} 수상 이미지 © {대상} 심의위원회」(상패는 「… 수상 상패 이미지」) — 형이 쓰던 그대로
 *  옛 길(KTAI_Publish_System → iNS 관리자 로그인)은 iNS 를 닫으면 끊기므로 쓰지 않는다.
 *  토큰: /etc/kt/ktaward-press.env (root:ubuntu 640 — 웹(www-data)은 못 읽음, 워커만)
 */
if (!defined('ABSPATH')) exit;

const KTAI_BA_AWARDS = array(
    '코리안 혁신 대상' => array('key'=>'INNOVATION', 'crystal'=>'innovation', 'emblem'=>'', 'short'=>'코리안 혁신'),
    '코리안 브랜드 대상' => array('key' => 'BRAND',    'crystal' => 'brand',    'emblem' => '/var/www/html/brandawrds/brand_awards/brand_awards_ribon.png', 'short' => '코리안 브랜드'),
    '소비자 만족도 대상' => array('key' => 'CONSUMER', 'crystal' => 'consumer', 'emblem' => '/var/www/html/brandawrds/consumer/consumer_ribon.png',         'short' => '소비자 만족도'),
    '최고 경영인 대상'   => array('key' => 'CEO',      'crystal' => 'ceo',      'emblem' => '/var/www/html/brandawrds/top_leader/top_ribon.png',             'short' => '코리안 최고 경영인'),
    // 2026-11-25 형: KAITRUST AI 확인·인증도 기사 보도(무료) — 본사 섹션 「AI 인증」, 기자명 「KAITRUST AI 인증 심의위원회」(토큰 KTAWARD_TOKEN_AICERT). 상패 없음.
    'AI 기술 제품 확인' => array('key' => 'AICERT', 'crystal' => '', 'emblem' => '/var/www/html/brandawrds/aicert/emblem_product.png',    'short' => 'KAITRUST AI 기술 제품 확인', 'ai' => 1),
    'AI 전문기업 확인'  => array('key' => 'AICERT', 'crystal' => '', 'emblem' => '/var/www/html/brandawrds/aicert/emblem_company.png',    'short' => 'KAITRUST AI 전문기업 확인',  'ai' => 1),
    'AI 사업 인증'      => array('key' => 'AICERT', 'crystal' => '', 'emblem' => '/var/www/html/brandawrds/aicert/emblem_business.png',   'short' => 'KAITRUST AI 사업 인증',      'ai' => 1),
    'AI 기술 인증'      => array('key' => 'AICERT', 'crystal' => '', 'emblem' => '/var/www/html/brandawrds/aicert/emblem_technology.png', 'short' => 'KAITRUST AI 기술 인증',      'ai' => 1),
);
const KTAI_BA_PLAQUE_MIN = 550000;   // 신청 접수 admin-page.php 의 상패 등급 기준과 같게

/** [송출] 버튼: 대기열에 올림 */
function ktai_ba_package_enqueue($app_id, $job) {
    global $wpdb;
    $t = $wpdb->base_prefix . 'ktrecruit_applications';
    $row = $wpdb->get_row($wpdb->prepare("SELECT application_details FROM $t WHERE id=%d", $app_id));
    if (!$row) return new WP_Error('no_app', '신청 정보 없음');
    $d = json_decode($row->application_details ?: '{}', true) ?: array();
    $d['ktai_article']['publish'] = array_merge($job, array('status' => 'queued', 'queued_at' => current_time('mysql'), 'requested_by' => get_current_user_id(), 'attempts' => 0));
    $wpdb->update($t, array('application_details' => wp_json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array('id' => $app_id));
    return true;
}

function ktai_ba_env() {
    static $e = null; if ($e !== null) return $e;
    $e = array();
    foreach (@file('/etc/kt/ktaward-press.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array() as $l) { if (strpos($l, '=') !== false) { list($k, $v) = explode('=', $l, 2); $e[trim($k)] = trim($v); } }
    return $e;
}

/** 본사 업로드 주소 → 서버 파일 경로 */
function ktai_ba_local($url) {
    $p = preg_replace('#^https?://(www\.)?thekoreantoday\.com/wp-content/uploads/#', '/var/www/html/wp-content/uploads/', (string) $url);
    // 2026-12-10 본사 생성기(KT_Gen_Brand)는 상장을 www.thekorean.today 에 만든다 — 이 길을 몰라 「상장 이미지(front/back)가 없음」으로 송출이 멈췄다(#886)
    if ($p === (string) $url) $p = preg_replace('#^https?://(www\.)?thekorean\.today/wp-content/uploads/#', '/var/www/koreantoday/wp-content/uploads/', (string) $url);
    return ($p !== $url && is_readable($p)) ? $p : '';
}

/** 2026-12-10 신청자 사진 → 올릴 사본(가로 최대 1600 JPEG, 휴대폰 사진 돌아감 바로잡기). 업로드 폴더 안 그림만. 실패면 '' */
function ktai_ba_photo_copy($file, $app_id, $i) {
    $up = wp_upload_dir(); $base = realpath($up['basedir']); $real = $file !== '' ? realpath($file) : false;
    if (!$base || !$real || strpos($real, $base . '/') !== 0 || !is_readable($real) || filesize($real) > 12 * 1024 * 1024) return '';
    $im = @imagecreatefromstring((string) file_get_contents($real)); if (!$im) return '';
    if (function_exists('exif_read_data') && @exif_imagetype($real) === IMAGETYPE_JPEG) {
        $o = (int) ((@exif_read_data($real))['Orientation'] ?? 1);
        if ($o === 3) $im = imagerotate($im, 180, 0); elseif ($o === 6) $im = imagerotate($im, -90, 0); elseif ($o === 8) $im = imagerotate($im, 90, 0);
    }
    $w = imagesx($im); $h = imagesy($im); $nw = min(1600, $w); $nh = (int) round($h * $nw / max(1, $w));
    $out = imagecreatetruecolor($nw, $nh); imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $dst = sys_get_temp_dir() . '/kt-ba-photo-' . (int) $app_id . '-' . (int) $i . '-' . time() . '.jpg';
    $ok = imagejpeg($out, $dst, 86); imagedestroy($im); imagedestroy($out);
    return ($ok && filesize($dst) > 1000) ? $dst : '';
}

function ktai_ba_api($method, $path, $token, $fields, $file = null) {
    $e = ktai_ba_env();
    $ch = curl_init(rtrim($e['KTAWARD_API'] ?? '', '/') . $path);
    if ($file) $fields['file'] = new CURLFile($file, mime_content_type($file) ?: 'image/png', basename($file));
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => array('Authorization: Bearer ' . $token), CURLOPT_POSTFIELDS => $file ? $fields : http_build_query($fields)));
    $b = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    $j = json_decode((string) $b, true);
    if ($code >= 300 || !is_array($j) || empty($j['ok'])) return new WP_Error('api', "API {$path} {$code} " . ($err ?: mb_substr(wp_strip_all_tags((string) ($j['message'] ?? $b)), 0, 200)));
    return $j;
}

/** 본문 사진 표(우리 편집기와 같은 모양) */
function ktai_ba_img_html($url, $id, $caption) {
    $alt = esc_attr($caption);
    return '<table class="body_img_table body_img_center" style="width: 578px;" border="0" cellspacing="0" align="center"><tbody><tr><td>'
        . '<div class="body_img_table2"><img id="img_pop_view" style="cursor: pointer;" src="' . esc_url($url) . '" alt="' . $alt . '" width="578" border="0" data-kt-id="' . (int) $id . '" /></div>'
        . ($caption !== '' ? '<p class="body_img_caption">' . esc_html($caption) . '</p>' : '')
        . '</td></tr></tbody></table>';
}

/** 2026-11-02 형: 세로 리본 엠블럼을 메인사진으로 쓰면 16:9 썸네일이 가운데만 크게 잘려 흉함 → 1200×675 깨끗한 바탕 가운데에 엠블럼 전체를 작게 앉힌 표지(JPEG 임시 파일) */
function ktai_ba_emblem_cover($src) {
    if (!is_readable($src) || !function_exists('imagecreatefrompng')) return '';
    $em = @imagecreatefrompng($src); if (!$em) return '';
    $W = 1200; $H = 675; $c = imagecreatetruecolor($W, $H);
    for ($y = 0; $y < $H; $y++) {   // 위 → 아래 아주 옅은 청회색 그라데이션
        $t = $y / $H; $r = (int) (248 - 12 * $t); $g = (int) (250 - 10 * $t); $b = (int) (253 - 6 * $t);
        imageline($c, 0, $y, $W, $y, imagecolorallocate($c, $r, $g, $b));
    }
    $ew = imagesx($em); $eh = imagesy($em); $th = (int) round($H * 0.84); $tw = (int) round($ew * $th / max(1, $eh));
    if ($tw > $W * 0.9) { $tw = (int) round($W * 0.9); $th = (int) round($eh * $tw / max(1, $ew)); }
    imagealphablending($c, true);
    imagecopyresampled($c, $em, (int) (($W - $tw) / 2), (int) (($H - $th) / 2), 0, 0, $tw, $th, $ew, $eh);
    $out = sys_get_temp_dir() . '/kt-ba-cover-' . md5($src . microtime()) . '.jpg';
    imagejpeg($c, $out, 88); imagedestroy($c); imagedestroy($em);
    return is_readable($out) ? $out : '';
}

/** 사진들을 문단 사이에 끼움: 첫 사진은 1문단 뒤, 가운데 사진들은 고르게, 마지막(엠블럼)은 맨 끝 */
function ktai_ba_weave($body, $mid, $last) {
    $parts = preg_split('#(?<=</p>)#i', $body, -1, PREG_SPLIT_NO_EMPTY);
    $n = count($parts);
    if ($n < 2) return $body . implode('', $mid) . $last;
    $slots = array();
    $k = count($mid);
    foreach ($mid as $i => $html) {
        $at = ($i === 0) ? 1 : (int) round(1 + ($n - 2) * $i / max(1, $k));   // 0번째 = 1문단 뒤, 나머지는 고르게(끝 직전까지)
        $slots[min(max($at, 1), $n - 1)][] = $html;
    }
    $out = '';
    foreach ($parts as $i => $p) { $out .= $p; if (!empty($slots[$i + 1])) $out .= implode('', $slots[$i + 1]); }
    return $out . $last;
}

/**
 * 꾸러미 만들어 올리기. $dry=true 면 사진·상패만 준비하고 결과를 돌려줌(올리지 않음)
 * @return array|WP_Error ['post_id','preview','images'=>[…]]
 */
function ktai_ba_package_run($app_id, $job, $dry = false) {
    global $wpdb;
    $t = $wpdb->base_prefix . 'ktrecruit_applications';
    $app = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $app_id));
    if (!$app) return new WP_Error('no_app', '신청 정보 없음');
    $d = json_decode($app->application_details ?: '{}', true) ?: array();
    $award = (string) ($job['section2'] ?? '');
    if (!isset(KTAI_BA_AWARDS[$award])) return new WP_Error('award', '시상 이름을 모름: ' . $award);
    $A = KTAI_BA_AWARDS[$award];
    $env = ktai_ba_env(); $token = $env['KTAWARD_TOKEN_' . $A['key']] ?? '';
    if (!$dry && strlen($token) < 30) return new WP_Error('token', '새 사이트 송출 토큰 없음(/etc/kt/ktaward-press.env)');

    $brand = trim((string) ($d['brand'] ?? '')) ?: trim((string) ($d['company'] ?? $app->name));
    require_once '/var/www/html/brandawrds/innovation/render.php';
    $date = substr((string) ($d['award_issue_date'] ?? ($app->payment_date ?: current_time('mysql'))), 0, 10);
    $year = (string) kia_year($d, $date);
    if ($A['key'] === 'INNOVATION') $A['emblem'] = kia_asset_file('ribon', (int)$year);
    elseif (empty($A['ai']) && (int) $year > 2026) {   // 2026-12-24 원본 리본 그림엔 2026 이 박혀 있다 — 수상 연도 그림으로(메일 엠블럼 ZIP 과 같은 곳). 못 만들면 옛 연도로 내보내지 않고 멈춘다
        try { require_once '/var/local/kt-year/config.php'; if (kt_year_on()) $A['emblem'] = kt_year_asset_path(basename($A['emblem']), (int) $year); }
        catch (Throwable $e) { return new WP_Error('emblem', $year . '년 엠블럼을 만들지 못함: ' . $e->getMessage()); }
    }
    $is_ai = !empty($A['ai']);
    $credit = $is_ai ? '© KAITRUST AI 인증 심의위원회' : '© ' . $award . ' 심의위원회';
    $cap = '[코리안투데이] ' . $brand . ', ' . $year . ' ' . $A['short'] . ' 수상 이미지 ' . $credit;
    $cap_plaque = '[코리안투데이] ' . $brand . ', ' . $year . ' ' . $A['short'] . ' 수상 상패 이미지 ' . $credit;

    // ①② 상장(국문 먼저, 영문 신청이면 뒤에)
    $ba = (array) ($d['brand_awards'] ?? array());
    $pick = function ($suffix) use ($ba, $award) {
        foreach (array($award . $suffix, $award . ' [KO]' . $suffix) as $k) if (!empty($ba[$k])) return $ba[$k];
        return '';
    };
    $files = array();
    // 생성기의 back = 흰 상장, front = 빨간 수상 카드 → 형 기사 순서대로 흰 상장 먼저
    $capk = $is_ai ? array('_back' => ' 증서 ', '_front' => ' 기념 카드 ') : array('_back' => ' 대상 상장 ', '_front' => ' 대상 수상 기념 카드 ');   // 2026-11-04 형: 「수상 이미지」만으론 무엇인지 몰라 사진 점검 참고 → 상장/기념 카드로 구분
    foreach (array('_back', '_front') as $s) { $p = ktai_ba_local($pick($s)); if ($p) $files[] = array($p, '[코리안투데이] ' . $brand . ', ' . $year . ' ' . $A['short'] . $capk[$s] . $credit, 'cert'); }
    if (count($files) < 2) return new WP_Error('certs', '상장 이미지(front/back)가 없음 — 신청 접수 화면에서 상장을 먼저 만들어 주세요');
    foreach (array('_back', '_front') as $s) { $p = ktai_ba_local($ba[$award . ' [EN]' . $s] ?? ''); if ($p) $files[] = array($p, '[코리안투데이] ' . $brand . ', ' . $year . ' ' . $A['short'] . ($is_ai ? ' 영문' . $capk[$s] : ('_back' === $s ? ' 대상 영문 상장 ' : ' 대상 영문 수상 기념 카드 ')) . $credit, 'cert_en'); }   // 2026-12-24 「코리안 혁신 영문 대상 상장」 → 「코리안 혁신 대상 영문 상장」

    // ②-2 신청자가 올린 기사 사진(2026-12-10 형) — 최대 5장, 가로 1600 JPEG 사본으로 올리고(원본은 그대로), 설명은 「사진 설명」 칸의 같은 줄
    $pnotes = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) ($d['press']['photo_notes'] ?? '')))));
    $pfrom = trim((string) ($d['company'] ?? '')) ?: $brand;
    foreach (array_slice((array) ($d['press']['photos'] ?? array()), 0, 5) as $pi => $ph) {
        $pp = ktai_ba_photo_copy((string) ($ph['file'] ?? ''), (int) $app_id, (int) $pi);
        if ($pp) $files[] = array($pp, '[코리안투데이] ' . (isset($pnotes[$pi]) ? mb_substr($pnotes[$pi], 0, 80) : $brand) . ' (사진 제공: ' . $pfrom . ')', 'photo');
    }

    // ③ 상패(55만 원 이상)
    $plaque = !$is_ai && (int) ($d['award_unit_price'] ?? $app->amount) >= KTAI_BA_PLAQUE_MIN;   // AI 확인·인증은 상패가 없다
    if ($plaque) {
        $out = sys_get_temp_dir() . '/kt-plaque-' . (int) $app_id . '-' . time() . '.png';
        $json = wp_json_encode(array('type' => $A['crystal'], 'year' => $year, 'industry' => (string) ($d['industry'] ?? ''), 'brand' => $brand,
            'company' => (string) ($d['company'] ?? $app->name), 'rep' => (string) ($d['representative'] ?? $app->name), 'date' => $date), JSON_UNESCAPED_UNICODE);
        $node = 'node'; foreach (array_merge(glob('/home/ubuntu/.nvm/versions/node/*/bin/node') ?: array(), array('/usr/local/bin/node', '/usr/bin/node')) as $nb) if (is_executable($nb)) { $node = $nb; break; }   // 크론은 PATH 에 nvm 이 없다
        $cmd = 'cd /tmp && timeout 120 ' . escapeshellarg($node) . ' /home/ubuntu/scripts/kt-crystal-capture.js ' . escapeshellarg($out) . ' ' . escapeshellarg($json) . ' 2>&1';
        $res = shell_exec($cmd);
        if (!is_readable($out) || filesize($out) < 10000) return new WP_Error('plaque', '상패 시안 만들기 실패: ' . mb_substr((string) $res, 0, 200));
        $files[] = array($out, $cap_plaque, 'plaque');
    }
    // ④ 리본 엠블럼
    if (!is_readable($A['emblem'])) return new WP_Error('emblem', '엠블럼 파일 없음: ' . $A['emblem']);
    $files[] = array($A['emblem'], '[코리안투데이] ' . $brand . ', ' . $year . ' ' . $A['short'] . ($is_ai ? ' 엠블럼 ' : ' 수상 엠블럼 ') . $credit, 'emblem');
    $cv = ktai_ba_emblem_cover($A['emblem']); if ($cv) $files[] = array($cv, '[코리안투데이] ' . $brand . ', ' . $year . ' ' . $A['short'] . ($is_ai ? ' 엠블럼 ' : ' 수상 엠블럼 ') . $credit, 'cover');   // 메인사진용 16:9 표지(본문엔 안 넣음)   // 2026-11-02 설명문 없이 붙어 품질 −1 → 설명문 넣음

    if ($dry) return array('post_id' => 0, 'preview' => '', 'plaque' => $plaque, 'images' => array_map(function ($f) { return array('kind' => $f[2], 'file' => $f[0], 'caption' => $f[1]); }, $files));

    // 올리기
    $up = array();
    foreach ($files as $f) {
        // 상장·상패·엠블럼은 글씨 보호로 워터마크 없음(3). 2026-11-02 형: 메인사진 표지만 오른쪽 아래 로고(2·southeast) — 다른 기사 썸네일과 같게
        $r = ktai_ba_api('POST', '/images', $token, in_array($f[2], array('cover', 'photo'), true) ? array('desc' => $f[1], 'watermark' => '2', 'img_po' => 'southeast') : array('desc' => $f[1], 'watermark' => '3'), $f[0]);
        if (is_wp_error($r)) return $r;
        $up[] = array('id' => (int) $r['id'], 'url' => (string) $r['url'], 'caption' => $f[1], 'kind' => $f[2]);
    }
    $mid = array(); $emblem = null; $cover = null;
    foreach ($up as $u) { if ($u['kind'] === 'emblem') $emblem = $u; elseif ($u['kind'] === 'cover') $cover = $u; else $mid[] = ktai_ba_img_html($u['url'], $u['id'], $u['caption']); }
    $body = ktai_ba_weave((string) $job['body'], $mid, $emblem ? ktai_ba_img_html($emblem['url'], $emblem['id'], $emblem['caption']) : '');
    $r = ktai_ba_api('POST', '/articles', $token, array('title' => (string) $job['title'], 'stitle' => (string) ($job['stitle'] ?? ''), 'keyword' => (string) ($job['keyword'] ?? ''),
        'section' => 'sc296', 'section2' => ($is_ai ? 'AI 인증' : $award), 'body' => $body, 'main_image' => $cover ? $cover['id'] : ($emblem ? $emblem['id'] : 0),
        // 2026-11-03 〈수상자 관련기사〉 — 준공 기념 신청자가 낸 「나를 소개한 기사」(확인된 것만)를 수상 기사 아래에
        //   + 「코투가 더 찾은 기사」 중 본사가 켜 둔 것(hw.more on) — 합쳐 최대 6 (2026-11-03 형 「다다익선」)
        'refs' => implode(',', array_slice(array_values(array_unique(array_merge(
            array_filter(array_map(function ($a) { return !empty($a['ok']) ? (string) ($a['url'] ?? '') : ''; }, (array) ($d['hw']['articles'] ?? array()))),
            array_filter(array_map(function ($m) { return !empty($m['on']) ? (string) ($m['url'] ?? '') : ''; }, (array) ($d['hw']['more'] ?? array())))))), 0, 6))));
    if (is_wp_error($r)) return $r;
    foreach ($files as $f) if (in_array($f[2], array('plaque', 'cover', 'photo'), true)) @unlink($f[0]);
    return array('post_id' => (int) $r['id'], 'uid' => (int) ($r['uid'] ?? 0), 'preview' => (string) ($r['preview'] ?? ''), 'review' => (string) ($r['review'] ?? ''), 'duplicate' => !empty($r['duplicate']), 'plaque' => $plaque, 'images' => count($up));
}

/** 워커에서: 대기열 처리 */
function ktai_ba_package_process_queue($limit = 2, $log = null) {
    global $wpdb;
    $t = $wpdb->base_prefix . 'ktrecruit_applications';
    $rows = $wpdb->get_results("SELECT id, application_details FROM {$t} WHERE type='brand_award' AND application_details LIKE '%\"publish\":{%\"status\":\"queued\"%' ORDER BY id ASC LIMIT " . (int) $limit);
    $n = 0;
    foreach ((array) $rows as $row) {
        $d = json_decode($row->application_details ?: '{}', true) ?: array();
        $job = $d['ktai_article']['publish'] ?? array();
        if (($job['status'] ?? '') !== 'queued') continue;
        $id = (int) $row->id;
        $job['status'] = 'running'; $job['started_at'] = current_time('mysql'); $job['attempts'] = (int) ($job['attempts'] ?? 0) + 1;
        $d['ktai_article']['publish'] = $job;
        $wpdb->update($t, array('application_details' => wp_json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array('id' => $id));
        $res = ktai_ba_package_run($id, $job);
        $d = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT application_details FROM {$t} WHERE id=%d", $id)) ?: '{}', true) ?: array();
        $admin = 'https://thekoreantoday.com/wp-admin/admin.php?page=kt-article-ai-brand-awards';
        if (is_wp_error($res)) {
            $d['ktai_article']['publish']['status'] = $job['attempts'] >= 3 ? 'failed' : 'queued';
            $d['ktai_article']['publish']['error'] = $res->get_error_message();
            $wpdb->update($t, array('application_details' => wp_json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array('id' => $id));
            if ($log) $log("  송출 실패 #$id: " . $res->get_error_message());
            if (function_exists('kt_notify')) kt_notify('🚨 브랜드대상 송출 실패', array('신청번호' => '#' . $id, '제목' => $job['title'] ?? '', '오류' => $res->get_error_message(), '시도' => $job['attempts'] . '회'), array('url' => $admin));
            continue;
        }
        $hold = 'https://www.thekorean.today/wp-admin/admin.php?page=kt-hold';
        $d['ktai_article']['publish']['status'] = 'done';
        $d['ktai_article']['publish']['finished_at'] = current_time('mysql');
        $d['ktai_article']['publish']['post_id'] = $res['post_id'];
        $d['ktai_article']['publish']['review_url'] = $res['review'] ?? '';   // 2026-12-24 로그인 없이 보는 검토 링크 — 크몽 안내 메시지에 저절로 들어간다
        $d['ktai_article']['post_url'] = $hold;
        $d['ktai_article']['published_at'] = current_time('mysql');
        unset($d['ktai_article']['draft']);
        $wpdb->update($t, array('application_details' => wp_json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array('id' => $id));
        $n++;
        if ($log) $log("  송출 완료 #$id → 새 사이트 보류기사 {$res['post_id']} (사진 {$res['images']}장" . ($res['plaque'] ? ', 상패 포함' : '') . ')');
        if (function_exists('kt_notify')) kt_notify('📰 브랜드대상 기사 송출 완료 (새 사이트 보류함)', array(
            '신청번호' => '#' . $id, '기사 제목' => $job['title'] ?? '', '시상 부문' => $job['section2'] ?? '',
            '붙인 사진' => $res['images'] . '장 (상장 2' . ($res['plaque'] ? ' · 상패' : '') . ' · 엠블럼=메인사진)',
            '해야 할 일' => '보류기사목록에서 검수 후 등록'), array('url' => $hold, 'url_text' => '보류기사목록 열기'));
    }
    return $n;
}
