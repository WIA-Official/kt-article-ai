<?php
/**
 * 스팟 기사 — 신청서 없이 자료 텍스트만으로 기사 초안 생성 후 송출 (2026-09-14)
 *
 * 왜 있는가:
 *   브랜드대상 기사는 신청서(ktrecruit_applications)가 있어야 생성된다.
 *   하지만 서비스 차원의 일회성 기사(수상 소식, 신규 서비스 출시 등)는 신청서가 없다.
 *   자료 텍스트만 붙여넣으면 같은 파이프라인(CLI 백엔드 → 하우스 포맷)으로 초안을 만든다.
 *
 * 구조(브랜드대상과 동일):
 *   웹(www-data)은 CLI 실행 불가 → [초안 생성]은 대기열 등록만 하고,
 *   ubuntu 크론 워커가 ktai_spot_process_queue() 를 호출해 실제 생성한다.
 */

if (!defined('ABSPATH')) exit;

const KTAI_SPOT_OPT = 'ktai_spot_jobs';
const KTAI_SPOT_MAX = 30;          // 보관 건수(오래된 것부터 정리)

function ktai_spot_jobs_get() {
    $j = get_site_option(KTAI_SPOT_OPT, array());
    return is_array($j) ? $j : array();
}
function ktai_spot_jobs_save($jobs) {
    if (count($jobs) > KTAI_SPOT_MAX) {
        ksort($jobs);
        $jobs = array_slice($jobs, -KTAI_SPOT_MAX, null, true);
    }
    update_site_option(KTAI_SPOT_OPT, $jobs);
}
function ktai_spot_notify($title, $fields = array(), $opts = array()) {
    if (function_exists('kt_notify')) kt_notify($title, $fields, $opts);
}

/* ── 관리자 메뉴 ─────────────────────────────────────────────── */
add_action('admin_menu', function() {
    // 스팟 기사는 본사 편집국 전용이다.
    // 브랜드대상과 달리 "본인 지부 신청 건"이라는 소유 개념이 없어 자료를 임의로 입력할 수 있으므로,
    // edit_posts 로 열어두면 네트워크의 지부 계정 누구나 본사로 기사를 밀어넣을 수 있다.
    // → 메뉴 등록 자체를 슈퍼관리자로 제한하고, capability 도 manage_network 로 이중 방어한다.
    if (!is_super_admin()) return;
    add_submenu_page(
        'kt-article-ai',
        '스팟 기사',
        '⚡ 스팟 기사',
        'manage_network',
        'kt-article-ai-spot',
        'ktai_spot_page'
    );
}, 21);

function ktai_spot_page() {
    if (!is_super_admin()) wp_die('권한이 없습니다. 스팟 기사는 본사 편집국 전용입니다.');
    $jobs = ktai_spot_jobs_get();
    krsort($jobs);
    $nonce = wp_create_nonce('ktai_spot');
    $sections = array(
        'sc15:사회'            => array('교육 혁신','교육 정책','평생 교육','건강 혁신','정신 건강','복지 정책','사회 정의','시민 참여','통합 치유'),
        'sc83:경제'            => array('국방 산업','글로벌 경제','투자 및 자산관리','금융 기술(FinTech)','경제 정책 및 트렌드'),
        'sc7:기술'             => array('빅데이터','양자 컴퓨팅','인공지능(AI)','스타트업 생태계','지속 가능한 기술','모빌리티(전기차, 자율주행)'),
        'sc205:환경'           => array('기후 변화','녹색 기술','환경 정책','생태계 보존','재생 가능 에너지'),
        'sc77:K-Culture'       => array('K-Art','K-Pop','K-Book','K-Food','K-Game','K-Wave','K-Trend','K-Drama','K-Movie','K-Travel','K-Beauty','문화 다양성','글로벌 트렌드'),
        'sc445:사람을 듣는다'  => array('인물','홍보대사','사람을 듣는다'),
        'sc296:WIA'            => array('WIA Book','WIA SOOM','WIA 국제 인증','WIA Standards','AI 최고위 과정','WIA Languages','위아 평생교육원'),
    );
    ?>
    <div class="wrap">
      <h1>⚡ 스팟 기사</h1>
      <p style="color:#555;margin-top:4px;">
        신청서 없이 <b>자료 텍스트만으로</b> 기사 초안을 만듭니다. 생성은 서버 CLI가 처리하며 보통 1~2분 걸립니다.
        <br>※ 자료에 없는 사실은 만들어내지 않습니다. 수치·인용·기관명은 자료에 적어주세요.
      </p>

      <h2 style="margin-top:24px;">새 기사 자료</h2>
      <table class="form-table">
        <tr>
          <th style="width:120px;">분류</th>
          <td>
            <select id="spot-section">
              <?php foreach ($sections as $code => $subs): ?>
                <option value="<?php echo esc_attr($code); ?>" data-subs="<?php echo esc_attr(implode('|', $subs)); ?>"><?php echo esc_html($code); ?></option>
              <?php endforeach; ?>
            </select>
            <select id="spot-section2"></select>
          </td>
        </tr>
        <tr>
          <th>자료</th>
          <td>
            <textarea id="spot-release" rows="16" style="width:100%;font-family:monospace;font-size:13px;"
              placeholder="예)&#10;[기사 유형] 기업 수상 소식&#10;&#10;[핵심 사실 — 이 범위를 벗어난 사실을 만들지 말 것]&#10;- 기업: OOO&#10;- 수상: 2025년 △△대상 □□부문&#10;- 주최/주관/후원: ...&#10;&#10;[대표 소감]&#10;&quot;...&quot;&#10;&#10;[작성 지침]&#10;- 제공되지 않은 수치·인용을 만들지 말 것"></textarea>
            <p class="description">자료가 구체적일수록 기사가 정확해집니다. <b>모르는 건 비워두세요</b> — 비면 기사에도 “공개되지 않았다”로 처리됩니다.</p>
          </td>
        </tr>
      </table>
      <p><button class="button button-primary" id="spot-gen">🤖 초안 생성</button> <span id="spot-msg" style="margin-left:10px;"></span></p>

      <h2 style="margin-top:32px;">최근 작업</h2>
      <table class="widefat striped">
        <thead><tr><th style="width:130px;">생성시각</th><th style="width:90px;">상태</th><th>제목</th><th style="width:200px;">작업</th></tr></thead>
        <tbody>
        <?php if (!$jobs): ?>
          <tr><td colspan="4">아직 없습니다.</td></tr>
        <?php else: foreach ($jobs as $id => $j): ?>
          <tr>
            <td><?php echo esc_html($j['created_at'] ?? ''); ?></td>
            <td><?php
              $st = $j['status'] ?? '';
              $label = array('queued'=>'⏳ 대기','running'=>'⚙️ 생성중','done'=>'✅ 초안','published'=>'📤 송출됨','failed'=>'❌ 실패');
              echo esc_html($label[$st] ?? $st);
            ?></td>
            <td>
              <?php echo esc_html($j['draft']['title'] ?? '—'); ?>
              <?php if (!empty($j['error'])): ?><br><span style="color:#c00;font-size:12px;"><?php echo esc_html($j['error']); ?></span><?php endif; ?>
              <?php if (!empty($j['post_url'])): ?><br><a href="<?php echo esc_url($j['post_url']); ?>" target="_blank"><?php echo esc_html($j['post_url']); ?></a><?php endif; ?>
            </td>
            <td>
              <?php if (($j['status'] ?? '') === 'done'): ?>
                <button class="button spot-view" data-id="<?php echo esc_attr($id); ?>">초안 보기</button>
                <button class="button button-primary spot-pub" data-id="<?php echo esc_attr($id); ?>">송출</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <script>
    (function($){
      const nonce = '<?php echo esc_js($nonce); ?>';
      function syncSubs(){
        const opt = $('#spot-section option:selected');
        const subs = (opt.data('subs')||'').split('|');
        $('#spot-section2').empty();
        subs.forEach(s => $('#spot-section2').append($('<option>').val(s).text(s)));
      }
      $('#spot-section').on('change', syncSubs); syncSubs();

      $('#spot-gen').on('click', function(){
        const rel = $('#spot-release').val().trim();
        if (rel.length < 50) { alert('자료가 너무 짧습니다. 최소한의 사실을 적어주세요.'); return; }
        const btn = $(this).prop('disabled', true).text('요청 중...');
        $.post(ajaxurl, {action:'ktai_spot_enqueue', nonce:nonce, release:rel,
                         section:$('#spot-section').val(), section2:$('#spot-section2').val()}, function(res){
          if (!res.success) { alert('❌ ' + (res.data||'실패')); btn.prop('disabled',false).text('🤖 초안 생성'); return; }
          const id = res.data.id, started = Date.now();
          btn.text('생성 중… (최대 5분)');
          $('#spot-msg').text('서버에서 생성 중입니다. 창을 닫아도 계속되고 완료되면 텔레그램으로 알려드립니다.');
          (function poll(){
            if (Date.now()-started > 300000) { alert('⏱ 아직 생성 중입니다. 잠시 후 목록을 새로고침하세요.'); location.reload(); return; }
            $.post(ajaxurl, {action:'ktai_spot_status', nonce:nonce, id:id}, function(r){
              if (r.success && r.data.status === 'done') { location.reload(); }
              else if (r.success && r.data.status === 'failed') { alert('❌ 생성 실패: ' + (r.data.error||'')); location.reload(); }
              else setTimeout(poll, 8000);
            }).fail(function(){ setTimeout(poll, 8000); });
          })();
        });
      });

      $('.spot-view').on('click', function(){
        $.post(ajaxurl, {action:'ktai_spot_status', nonce:nonce, id:$(this).data('id')}, function(r){
          if (!r.success || !r.data.draft) { alert('초안이 없습니다.'); return; }
          const d = r.data.draft;
          const w = window.open('', '_blank');
          w.document.write('<meta charset="utf-8"><title>'+d.title+'</title>'
            + '<div style="max-width:760px;margin:40px auto;font-family:sans-serif;">'
            + '<h1>'+d.title+'</h1><h3 style="color:#666;font-weight:400;">'+(d.stitle||'')+'</h3>'
            + '<p style="color:#888;font-size:13px;">'+(d.section||'')+' / '+(d.section2||'')+' · 키워드: '+(d.keyword||'')+'</p><hr>'
            + d.body + '</div>');
          w.document.close();
        });
      });

      $('.spot-pub').on('click', function(){
        if (!confirm('이 기사를 본사로 송출합니다. (보류 기사로 등록)\n진행할까요?')) return;
        const btn = $(this).prop('disabled', true).text('송출 중...');
        $.post(ajaxurl, {action:'ktai_spot_publish', nonce:nonce, id:$(this).data('id')}, function(r){
          if (r.success) { alert('✅ 송출 완료\n' + (r.data.post_url||'')); location.reload(); }
          else { alert('❌ 송출 실패\n' + (r.data||'')); btn.prop('disabled',false).text('송출'); }
        });
      });
    })(jQuery);
    </script>
    <?php
}

/* ── AJAX: 대기열 등록 ───────────────────────────────────────── */
add_action('wp_ajax_ktai_spot_enqueue', function() {
    if (!is_super_admin()) wp_send_json_error('권한 없음 — 스팟 기사는 본사 편집국 전용입니다.');
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_spot')) wp_send_json_error('보안 검증 실패');

    $release = trim(wp_unslash($_POST['release'] ?? ''));
    if (mb_strlen($release) < 50) wp_send_json_error('자료가 너무 짧습니다.');

    $jobs = ktai_spot_jobs_get();
    $id   = (string) round(microtime(true) * 1000);
    $jobs[$id] = array(
        'status'     => 'queued',
        'release'    => $release,
        'section'    => sanitize_text_field($_POST['section'] ?? 'sc15:사회'),
        'section2'   => sanitize_text_field($_POST['section2'] ?? ''),
        'created_at' => current_time('mysql'),
        'by'         => get_current_user_id(),
        'attempts'   => 0,
    );
    ktai_spot_jobs_save($jobs);

    ktai_spot_notify('⚡ 스팟 기사 생성 대기열 등록', array(
        '작업번호' => $id,
        '작업자'   => wp_get_current_user()->display_name,
        '분류'     => $jobs[$id]['section'] . ' / ' . $jobs[$id]['section2'],
    ), array('silent' => true));

    wp_send_json_success(array('id' => $id));
});

/* ── AJAX: 상태/초안 조회 ────────────────────────────────────── */
add_action('wp_ajax_ktai_spot_status', function() {
    if (!is_super_admin()) wp_send_json_error('권한 없음 — 스팟 기사는 본사 편집국 전용입니다.');
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_spot')) wp_send_json_error('보안 검증 실패');
    $jobs = ktai_spot_jobs_get();
    $id = sanitize_text_field($_POST['id'] ?? '');
    if (!isset($jobs[$id])) wp_send_json_error('작업 없음');
    $j = $jobs[$id];
    wp_send_json_success(array(
        'status' => $j['status'] ?? '',
        'error'  => $j['error'] ?? '',
        'draft'  => $j['draft'] ?? null,
    ));
});

/* ── AJAX: 송출 ──────────────────────────────────────────────── */
add_action('wp_ajax_ktai_spot_publish', function() {
    if (!is_super_admin()) wp_send_json_error('권한 없음 — 스팟 기사는 본사 편집국 전용입니다.');
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_spot')) wp_send_json_error('보안 검증 실패');

    $jobs = ktai_spot_jobs_get();
    $id = sanitize_text_field($_POST['id'] ?? '');
    if (!isset($jobs[$id]) || empty($jobs[$id]['draft'])) wp_send_json_error('초안이 없습니다.');

    $d = $jobs[$id]['draft'];
    $user_id = get_current_user_id();
    if (!KTAI_Publish_System::has_credentials($user_id)) {
        wp_send_json_error('본사 계정이 설정되지 않았습니다. 사용자 프로필에서 먼저 설정하세요.');
    }
    $r = KTAI_Publish_System::publish(
        $user_id, $d['title'], $d['body'], $d['section'], $d['section2'],
        $d['stitle'], $d['keyword'], array(), array(), true, ''
    );
    if (empty($r['success'])) wp_send_json_error($r['error'] ?? '송출 실패');

    $jobs = ktai_spot_jobs_get();               // 경합 방지: 다시 읽어 갱신
    $jobs[$id]['status']       = 'published';
    $jobs[$id]['post_url']     = $r['post_url'] ?? '';
    $jobs[$id]['published_at'] = current_time('mysql');
    ktai_spot_jobs_save($jobs);

    ktai_spot_notify('📤 스팟 기사 송출 완료 (보류함 등록)', array(
        '제목'   => $d['title'],
        'URL'    => $r['post_url'] ?? '-',
        '작업자' => wp_get_current_user()->display_name,
    ));
    wp_send_json_success(array('post_url' => $r['post_url'] ?? ''));
});

/* ── 워커에서 호출: 대기열 처리 (CLI 전용) ───────────────────── */
function ktai_spot_process_queue($limit = 3) {
    if (PHP_SAPI !== 'cli') return 0;
    $done = 0;
    $jobs = ktai_spot_jobs_get();
    foreach ($jobs as $id => $j) {
        if (($j['status'] ?? '') !== 'queued') continue;
        if ($done >= $limit) break;

        $attempts = (int) ($j['attempts'] ?? 0);
        $jobs = ktai_spot_jobs_get();
        $jobs[$id]['status']   = 'running';
        $jobs[$id]['attempts'] = $attempts + 1;
        ktai_spot_jobs_save($jobs);

        $release = $j['release'] . "\n\n[이미지 정보]\n본문 이미지 개수 N = 0\n";
        $r = KTAI_AI_Generator::generate_article($release, 1, '코리안투데이');

        $jobs = ktai_spot_jobs_get();
        if (is_wp_error($r) || empty($r['success'])) {
            $err = is_wp_error($r) ? $r->get_error_message() : ($r['error'] ?? '생성 실패');
            $jobs[$id]['status'] = ($attempts + 1) >= 3 ? 'failed' : 'queued';
            $jobs[$id]['error']  = $err;
            ktai_spot_jobs_save($jobs);
            if (($attempts + 1) >= 3) {
                ktai_spot_notify('⚠️ 스팟 기사 생성 실패', array('작업번호' => $id, '오류' => $err));
            }
            continue;
        }

        $meta = $r['meta'] ?? array();
        $html = $r['html'] ?? '';
        // 본문 머리의 제목/부제·래퍼 제거 (CMS 가 제목을 따로 렌더링 — 두 번 나오는 것 방지)
        $html = preg_replace('#^\s*<div[^>]*>#i', '', $html, 1);
        $html = preg_replace('#</div>\s*$#i', '', $html, 1);
        $html = preg_replace('#^\s*<h[12][^>]*>.*?</h[12]>\s*#isu', '', $html, 2);
        $html = trim($html);

        $chars = function($h) { return mb_strlen(preg_replace('/\s+/u', '', strip_tags($h))); };
        if ($chars($html) < 1500) {
            $exp = KTAI_AI_Generator::expand_to_target($html, $meta['title'] ?? '', 1500);
            if (is_string($exp) && $chars($exp) > $chars($html)) $html = $exp;
        }

        $jobs[$id]['status'] = 'done';
        $jobs[$id]['error']  = '';
        $jobs[$id]['draft']  = array(
            'title'    => $meta['title']    ?? '',
            'stitle'   => $meta['stitle']   ?? '',
            'keyword'  => $meta['keywords'] ?? '',
            // 분류는 관리자가 고른 값을 우선한다(AI 추정보다 사람 선택이 정확)
            'section'  => $j['section']  ?: ($meta['section']  ?? 'sc15:사회'),
            'section2' => $j['section2'] ?: ($meta['section2'] ?? ''),
            'body'     => $html,
        );
        $jobs[$id]['generated_at'] = current_time('mysql');
        ktai_spot_jobs_save($jobs);

        ktai_spot_notify('⚡ 스팟 기사 초안 생성 완료', array(
            '작업번호'  => $id,
            '제목'      => $jobs[$id]['draft']['title'],
            '본문 분량' => $chars($html) . '자',
            '다음 단계' => '초안 검토 → 송출',
        ), array('url' => admin_url('admin.php?page=kt-article-ai-spot'), 'url_text' => '스팟 기사 화면 열기'));
        $done++;
    }
    return $done;
}
