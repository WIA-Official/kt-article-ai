<?php
/**
 * 브랜드 대상 → 코리안투데이 기사 자동 생성 & 송출
 * - kt-article-ai 서브메뉴로 등장 (🏆 브랜드 대상 기사)
 * - kt-recruitment 의 brand_award 신청건 리스팅
 * - 결제 완료 + application_details.press 있는 건만 기사 생성 가능
 * - AI 생성 → 수동 검토 → 1클릭 송출 (KTAI_Publish_System::publish)
 */

if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/brand-awards-package.php';   // 2026-10-28 송출 꾸러미

// 서브메뉴 등록
// 실시간 알림 — 기사 파이프라인 단계별로 텔레그램 푸시
if (file_exists('/var/www/html/includes/kt-notify.php')) {
    require_once '/var/www/html/includes/kt-notify.php';
}
if (!function_exists('ktai_ba_notify')) {
    function ktai_ba_notify($title, $fields = array(), $opts = array()) {
        if (function_exists('kt_notify')) kt_notify($title, $fields, $opts);
    }
}

add_action('admin_menu', function() {
    add_submenu_page(
        'kt-article-ai',
        '브랜드 대상 기사',
        '🏆 브랜드 대상 기사',
        'edit_posts',
        'kt-article-ai-brand-awards',
        'ktai_brand_awards_page'
    );
}, 20);

function ktai_brand_awards_page() {
    global $wpdb;
    $table = $wpdb->base_prefix . 'ktrecruit_applications';
    $apps = $wpdb->get_results("
        SELECT id, name, email, phone, memo, application_details, payment_status, status, amount, created_at, payment_date
        FROM $table
        WHERE type = 'brand_award'
        ORDER BY created_at DESC
        LIMIT 100
    ");
    ?>
    <div class="wrap ktai-ba-wrap">
        <style>
        .ktai-ba-wrap .ktai-ba-scroll{overflow-x:auto;max-width:100%;-webkit-overflow-scrolling:touch}
        .ktai-ba-wrap .ktai-ba-scroll table{table-layout:auto;min-width:1000px;width:100%}
        .ktai-ba-wrap .ktai-ba-scroll th,.ktai-ba-wrap .ktai-ba-scroll td{overflow-wrap:break-word}
        .ktai-ba-wrap .ktai-ba-scroll th:nth-child(2),.ktai-ba-wrap .ktai-ba-scroll td:nth-child(2){min-width:170px;overflow-wrap:anywhere}
        .ktai-ba-wrap .ktai-ba-scroll th:first-child,.ktai-ba-wrap .ktai-ba-scroll td:first-child{white-space:nowrap;min-width:48px}
        .ktai-ba-wrap .ktai-ba-scroll td:nth-child(3){word-break:keep-all;min-width:130px}
        .ktai-ba-wrap .ktai-ba-scroll td:last-child{min-width:290px}
        /* 1200px 미만: 열이 많아 표 안에서 가로 스크롤 — 고정(sticky) 열로 다른 열을 가리지 않고, 안내 문구로 스크롤을 알린다 */
        .ktai-ba-wrap .ktai-scroll-hint{display:none;margin:14px 0 -12px;padding:6px 10px;background:#fff8e5;border-left:4px solid #dba617;font-size:12.5px;color:#50575e}
        @media (max-width:1199px){.ktai-ba-wrap .ktai-scroll-hint{display:block}}
        @media (min-width:1200px){.ktai-ba-wrap .ktai-ba-scroll table{min-width:0}}
        .ktai-ba-wrap .ktai-ba-scroll td:last-child .button{margin:0 2px 4px 0}
        .ktai-ba-wrap .ktai-ba-scroll th:nth-child(4),.ktai-ba-wrap .ktai-ba-scroll td:nth-child(4){white-space:nowrap;min-width:64px}
        .ktai-ba-wrap .ktai-ba-scroll th:nth-child(5),.ktai-ba-wrap .ktai-ba-scroll td:nth-child(5),
        .ktai-ba-wrap .ktai-ba-scroll th:nth-child(6),.ktai-ba-wrap .ktai-ba-scroll td:nth-child(6){white-space:nowrap;min-width:92px}
        .ktai-ba-wrap .ktai-ba-scroll th:nth-child(7),.ktai-ba-wrap .ktai-ba-scroll td:nth-child(7){min-width:120px}
        .ktai-ba-wrap .ktai-ba-scroll{background:linear-gradient(to right,#f0f0f1 30%,rgba(240,240,241,0)) 0 0/40px 100% no-repeat local,linear-gradient(to left,#f0f0f1 30%,rgba(240,240,241,0)) 100% 0/40px 100% no-repeat local,linear-gradient(to right,rgba(0,0,0,.2),rgba(0,0,0,0)) 0 0/12px 100% no-repeat scroll,linear-gradient(to left,rgba(0,0,0,.2),rgba(0,0,0,0)) 100% 0/12px 100% no-repeat scroll}
        </style>
        <h1>🏆 브랜드 대상 기사 자동 생성</h1>
        <p style="background:#fef3c7;border-left:4px solid #f59e0b;padding:12px 16px;margin:16px 0;border-radius:4px;">
            결제 완료된 브랜드 대상 신청건을 AI 기사로 자동 변환 후 코리안투데이에 송출합니다.
            <br>카테고리: <code>sc296:WIA</code> → 서브: <code>코리안 브랜드 대상 / 최고 경영인 대상 / 소비자 만족도 대상 / 코리안 혁신 대상</code>
        </p>

        <p class="ktai-scroll-hint">↔ 화면이 좁아 표가 옆으로 더 있습니다 — 좌우로 밀면 <b>기사상태 · 송출 현황 · 작업</b> 열이 보입니다.</p>
        <div class="ktai-ba-scroll" style="margin-top:20px;">
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width:60px;">ID</th>
                    <th>신청자·회사</th>
                    <th style="width:160px;">신청 시상</th>
                    <th style="width:90px;">언어</th>
                    <th style="width:100px;">결제</th>
                    <th style="width:100px;">기사상태</th>
                    <th style="width:150px;">송출 현황</th>
                    <th style="width:230px;">작업</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($apps)): ?>
                    <tr><td colspan="8" style="text-align:center;padding:30px;color:#64748b;">신청건이 없습니다.</td></tr>
                <?php else: foreach ($apps as $app):
                    $details = !empty($app->application_details) ? json_decode($app->application_details, true) : array();
                    $lang = ($details['lang'] ?? 'ko') === 'both' ? 'KO+EN' : 'KO';
                    $awards = '';
                    if (preg_match('/대상:\s*([^|]+)/', $app->memo ?: '', $m)) $awards = trim($m[1]);
                    $has_press = !empty($details['press']) && !empty($details['press']['highlights']);
                    $has_consent = !empty($details['press']['consent']);
                    $article_status = $details['ktai_article'] ?? null;
                    $ktai_live = ktai_ba_live_url($app->id, $details);   // 2026-11-14 「송출됨」이 보류함에 들어간 것인지 실제로 나간 것인지 구분
                    $is_paid = $app->payment_status === 'paid';
                ?>
                    <tr>
                        <td>#<?php echo $app->id; ?></td>
                        <td>
                            <strong><?php echo esc_html($app->name); ?></strong>
                            <div style="font-size:12px;color:#64748b;"><?php echo esc_html($app->email); ?></div>
                        </td>
                        <td style="font-size:12px;"><?php echo esc_html($awards); ?>
                            <?php
                            $doc = $details['press']['doc'] ?? null;
                            if (!empty($doc) && !empty($doc['url'])) {
                                $ico_map = ['pdf'=>'📕','hwp'=>'📘','hwpx'=>'📘','doc'=>'📄','docx'=>'📄','txt'=>'📝'];
                                $ico = $ico_map[$doc['ext']] ?? '📎';
                                echo '<br><a href="' . esc_url($doc['url']) . '" target="_blank" download style="font-size:11px;color:#3b82f6;text-decoration:none;" title="' . esc_attr($doc['name']) . '">' . $ico . ' 보도자료 ↓</a>';
                            }
                            // 2026-12-10 신청자가 올린 기사 사진 — 송출 때 본문에 자동으로 들어간다
                            $kt_ph = array_values(array_filter((array) ($details['press']['photos'] ?? array()), function ($x) { return !empty($x['url']); }));
                            if ($kt_ph) {
                                echo '<br><span style="font-size:11px;color:#047857;">🖼 사진 ' . count($kt_ph) . '장:';
                                foreach ($kt_ph as $kt_i => $kt_x) echo ' <a href="' . esc_url($kt_x['url']) . '" target="_blank" rel="noopener" style="color:#3b82f6;text-decoration:none;">' . ($kt_i + 1) . '</a>';
                                echo '</span>';
                            }
                            ?>
                        </td>
                        <td><?php echo $lang; ?></td>
                        <td>
                            <?php if ($is_paid): ?>
                                <span style="color:#059669;font-weight:600;">✅ 완료</span>
                            <?php else: ?>
                                <span style="color:#dc2626;">미입금</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ktai_live): ?>
                                <a href="<?php echo esc_url($ktai_live); ?>" target="_blank" style="color:#059669;font-weight:600;" title="기사가 공개돼 있어요. 누르면 기사가 열려요.">📄 공개됨</a>
                            <?php elseif (!empty($article_status['post_url'])): ?>
                                <a href="https://www.thekorean.today/wp-admin/admin.php?page=kt-hold" target="_blank" style="color:#b45309;font-weight:600;" title="본사 보류함에 들어가 있어요. 보류함에서 등록해야 공개돼요(앞 기사와 30분 간격이면 잠시 예약으로 기다려요).">📥 보류함 · 아직 공개 전</a>
                            <?php elseif (!empty($article_status['draft'])): ?>
                                <span style="color:#f59e0b;">📝 초안</span>
                            <?php else: ?>
                                <span style="color:#9ca3af;">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            /* 송출 정원은 "수상 기사 N건"이 아니라, 고객이 알릴 일이 생겼을 때
                               원하는 시점에 쓰는 횟수다. 그런 이슈 기사는 수상 섹션에 없어 RSS 로 잡히지
                               않으므로, 관리자가 여기서 직접 "송출 1회로 기록"해야 집계가 맞는다. */
                            $q = $details['article_quota'] ?? null;
                            if ($q):
                                $q_used = count($q['history'] ?? array()) + count($q['manual'] ?? array());
                                $q_total = (int)($q['total'] ?? 0);
                                $q_left = max(0, $q_total - $q_used);
                            ?>
                                <strong style="font-size:14px;color:<?php echo $q_left > 0 ? '#b45309' : '#059669'; ?>;">
                                    <?php echo $q_used; ?> / <?php echo $q_total; ?>회
                                </strong>
                                <?php if ($q_left > 0): ?>
                                    <div style="font-size:11px;color:#b45309;">잔여 <?php echo $q_left; ?>회</div>
                                    <button class="button button-small ktai-ba-record" style="margin-top:4px;"
                                            data-app-id="<?php echo $app->id; ?>"
                                            data-company="<?php echo esc_attr($details['company'] ?? $app->name); ?>"
                                            data-awards="<?php echo esc_attr(implode('|', $q['awards'] ?? array())); ?>"
                                            data-left="<?php echo $q_left; ?>">➕ 송출 기록</button>
                                <?php else: ?>
                                    <div style="font-size:11px;color:#059669;">모두 사용</div>
                                <?php endif; ?>
                                <?php if (!empty($q['manual'])): ?>
                                    <div style="font-size:11px;color:#64748b;margin-top:3px;">수동 <?php echo count($q['manual']); ?>건</div>
                                <?php endif; ?>
                                <?php if (!empty($details['portal_token'])): ?>
                                    <a href="https://awards.thekoreantoday.com/my/<?php echo esc_attr($details['portal_token']); ?>"
                                       target="_blank" style="font-size:11px;display:block;margin-top:3px;">🔗 수상사 포털</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color:#9ca3af;font-size:12px;">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$is_paid): ?>
                                <button class="button button-small" disabled style="opacity:.5;">입금대기</button>
                            <?php elseif (!$has_press): ?>
                                <button class="button button-small" disabled style="opacity:.5;" title="보도자료 정보 없음">📰 기사생성</button>
                                <small style="color:#dc2626;display:block;">보도자료 미입력</small>
                            <?php elseif (!$has_consent): ?>
                                <button class="button button-small" disabled style="opacity:.5;" title="기사 송출 미동의">📰 기사생성</button>
                                <small style="color:#dc2626;display:block;">송출 미동의</small>
                            <?php else: ?>
                                <button class="button button-small ktai-ba-generate" data-app-id="<?php echo $app->id; ?>">🤖 기사 생성</button>
                                <?php if (!empty($article_status['draft'])): ?>
                                    <button class="button button-small ktai-ba-view" data-app-id="<?php echo $app->id; ?>">👁 검토</button>
                                    <button class="button button-primary button-small ktai-ba-publish" data-app-id="<?php echo $app->id; ?>">📤 송출</button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
        </div>

        <!-- 송출 기록 모달 (2026-09-19) -->
        <div id="ktai-ba-rec" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:99999;padding:30px;overflow:auto;">
          <div style="max-width:620px;margin:60px auto;background:#fff;border-radius:10px;padding:28px;">
            <h2 style="margin:0 0 6px;">송출 1회로 기록</h2>
            <p style="color:#64748b;font-size:13px;margin:0 0 18px;">
              이미 코리안투데이에 나간 기사를 이 신청건의 <strong>송출 횟수 1회</strong>로 기록합니다.<br>
              수상 기사는 자동으로 집계되므로, <strong>수상 기사가 아닌 이슈 기사</strong>만 여기서 기록하세요.
            </p>
            <div style="background:#f8fafc;border-radius:6px;padding:12px 14px;margin-bottom:16px;font-size:13px;">
              <strong id="ktai-rec-company"></strong>
              <span id="ktai-rec-left" style="color:#b45309;margin-left:8px;"></span>
            </div>

            <div style="margin-bottom:14px;">
              <label><strong>기사 주소 또는 uid</strong> <span style="color:#dc2626;">*</span></label>
              <input type="text" id="ktai-rec-uid" style="width:100%;padding:10px;"
                     placeholder="https://thekorean.today/sub_read.html?uid=47839  또는  47839">
              <small style="color:#64748b;">주소를 통째로 붙여넣어도 됩니다.</small>
            </div>

            <div style="margin-bottom:14px;">
              <label><strong>기사 제목</strong> <span style="color:#dc2626;">*</span></label>
              <input type="text" id="ktai-rec-title" style="width:100%;padding:10px;" placeholder="기사 제목을 그대로 입력">
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px;">
              <div>
                <label><strong>어느 시상 몫인가</strong></label>
                <select id="ktai-rec-award" style="width:100%;padding:9px;"></select>
              </div>
              <div>
                <label><strong>게재일</strong></label>
                <input type="date" id="ktai-rec-date" style="width:100%;padding:8px;">
              </div>
            </div>

            <div style="margin-bottom:18px;">
              <label><strong>메모</strong> <span style="color:#64748b;font-weight:400;">(선택)</span></label>
              <input type="text" id="ktai-rec-memo" style="width:100%;padding:10px;" placeholder="예: 신규 세미나 출시 요청 반영">
            </div>

            <div style="text-align:right;">
              <button type="button" class="button" onclick="document.getElementById('ktai-ba-rec').style.display='none'">취소</button>
              <button type="button" class="button button-primary" id="ktai-rec-save">송출 1회로 기록</button>
            </div>
          </div>
        </div>

        <!-- 검토 모달 -->
        <div id="ktai-ba-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:99999;padding:30px;overflow:auto;">
            <div style="max-width:900px;margin:30px auto;background:white;border-radius:10px;padding:30px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
                    <h2 style="margin:0;">기사 검토 및 수정</h2>
                    <button type="button" class="button" onclick="document.getElementById('ktai-ba-modal').style.display='none'">닫기</button>
                </div>
                <p style="color:#64748b;font-size:13px;margin-bottom:12px;">※ 아래 내용을 직접 수정 후 "송출" 버튼을 누르세요.</p>
                <div style="margin-bottom:12px;"><label><strong>제목</strong></label><input type="text" id="ktai-ba-title" style="width:100%;padding:10px;font-size:15px;"></div>
                <div style="margin-bottom:12px;"><label><strong>부제</strong></label><input type="text" id="ktai-ba-stitle" style="width:100%;padding:8px;"></div>
                <div style="margin-bottom:12px;"><label><strong>키워드</strong></label><input type="text" id="ktai-ba-keyword" style="width:100%;padding:8px;"></div>
                <div style="margin-bottom:12px;">
                    <label><strong>서브 카테고리</strong></label>
                    <select id="ktai-ba-section2" style="padding:8px;width:300px;">
                        <option value="코리안 브랜드 대상">코리안 브랜드 대상</option>
                        <option value="최고 경영인 대상">최고 경영인 대상</option>
                        <option value="소비자 만족도 대상">소비자 만족도 대상</option>
                        <option value="코리안 혁신 대상">코리안 혁신 대상</option>
                        <option value="AI 기술 제품 확인">AI 기술 제품 확인 (AI 인증 섹션)</option>
                        <option value="AI 전문기업 확인">AI 전문기업 확인 (AI 인증 섹션)</option>
                        <option value="AI 사업 인증">AI 사업 인증 (AI 인증 섹션)</option>
                        <option value="AI 기술 인증">AI 기술 인증 (AI 인증 섹션)</option>
                    </select>
                </div>
                <div style="margin-bottom:12px;"><label><strong>본문 (HTML)</strong></label><textarea id="ktai-ba-body" style="width:100%;min-height:400px;font-family:monospace;font-size:13px;padding:10px;"></textarea></div>
                <input type="hidden" id="ktai-ba-appid">

                <!-- 보류 송출 안내 -->
                <div style="margin-top:14px;padding:12px 16px;background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;font-size:13px;color:#1e3a8a;line-height:1.7;">
                    <strong style="color:#1d4ed8;">📌 송출은 「보류기사」로 등록됩니다 (자정작용)</strong><br>
                    본사(thekorean.today)에 글이 올라가지만 외부 노출은 차단됩니다. 본사 admin 검수 후 「정식 게재」 시 외부 공개됩니다.
                </div>

                <div style="text-align:right;margin-top:16px;">
                    <button type="button" class="button" onclick="document.getElementById('ktai-ba-modal').style.display='none'">취소</button>
                    <button type="button" class="button button-primary" id="ktai-ba-do-publish">📤 코리안투데이 송출 (보류기사로)</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function(){
        const ajaxurl = '<?php echo admin_url('admin-ajax.php'); ?>';
        const nonce = '<?php echo wp_create_nonce('ktai_brand_awards'); ?>';

        // ── 송출 기록 ──────────────────────────────────
        let recAppId = null;
        document.querySelectorAll('.ktai-ba-record').forEach(function(btn){
            btn.addEventListener('click', function(){
                recAppId = this.dataset.appId;
                document.getElementById('ktai-rec-company').textContent = this.dataset.company;
                document.getElementById('ktai-rec-left').textContent = '잔여 ' + this.dataset.left + '회';
                const sel = document.getElementById('ktai-rec-award');
                sel.innerHTML = '';
                (this.dataset.awards || '').split('|').filter(Boolean).forEach(function(a){
                    const o = document.createElement('option'); o.value = a; o.textContent = a; sel.appendChild(o);
                });
                document.getElementById('ktai-rec-uid').value = '';
                document.getElementById('ktai-rec-title').value = '';
                document.getElementById('ktai-rec-memo').value = '';
                document.getElementById('ktai-rec-date').value = new Date().toISOString().slice(0,10);
                document.getElementById('ktai-ba-rec').style.display = 'block';
            });
        });

        document.getElementById('ktai-rec-save')?.addEventListener('click', function(){
            const raw = document.getElementById('ktai-rec-uid').value.trim();
            // 주소를 통째로 붙여넣는 경우가 많다 — uid 만 뽑아낸다
            const m = raw.match(/uid=(\d+)/) || raw.match(/^(\d+)$/);
            if (!m) { alert('기사 주소 또는 uid 를 확인해 주세요.'); return; }
            const title = document.getElementById('ktai-rec-title').value.trim();
            if (!title) { alert('기사 제목을 입력해 주세요.'); return; }

            const btn = this; btn.disabled = true; btn.textContent = '기록 중...';
            fetch(ajaxurl, { method:'POST', body: new URLSearchParams({
                action: 'ktai_ba_record_dispatch', nonce: nonce,
                app_id: recAppId, uid: m[1], title: title,
                award: document.getElementById('ktai-rec-award').value,
                date:  document.getElementById('ktai-rec-date').value,
                memo:  document.getElementById('ktai-rec-memo').value
            })})
            .then(r => r.json())
            .then(res => {
                if (res.success) { alert('✅ ' + res.data.message); location.reload(); }
                else { alert('❌ ' + (res.data && res.data.message ? res.data.message : '기록 실패')); }
            })
            .catch(e => alert('❌ ' + e))
            .finally(() => { btn.disabled = false; btn.textContent = '송출 1회로 기록'; });
        });

        document.querySelectorAll('.ktai-ba-generate').forEach(function(btn){
            btn.addEventListener('click', function(){
                const appId = this.dataset.appId;
                if (!confirm('AI가 기사 초안을 생성합니다. (크레딧 1개 소모)\n진행할까요?')) return;
                btn.disabled = true; btn.textContent = '요청 중...';
                jQuery.post(ajaxurl, {action:'ktai_ba_generate', nonce:nonce, app_id:appId}, function(res){
                    if (!res.success) {
                        alert('❌ ' + (res.data || '실패'));
                        btn.disabled = false; btn.textContent = '🤖 기사 생성';
                        return;
                    }
                    // CLI 백엔드는 크론 워커가 처리하므로 즉시 끝나지 않는다(보통 60~90초).
                    // 완료될 때까지 초안을 폴링한다. 창을 닫아도 생성은 계속되고 텔레그램으로 알림이 간다.
                    const started = Date.now();
                    const MAX_MS = 5 * 60 * 1000;
                    btn.textContent = '생성 중… (최대 5분)';
                    (function poll(){
                        if (Date.now() - started > MAX_MS) {
                            alert('⏱ 아직 생성 중입니다.\n창을 닫으셔도 됩니다 — 완료되면 텔레그램으로 알려드립니다.\n나중에 [초안 보기]를 눌러 확인하세요.');
                            btn.disabled = false; btn.textContent = '🤖 기사 생성';
                            return;
                        }
                        jQuery.post(ajaxurl, {action:'ktai_ba_get_draft', nonce:nonce, app_id:appId}, function(r2){
                            if (r2.success) {
                                const secs = Math.round((Date.now() - started)/1000);
                                alert('✅ 초안 생성 완료 (' + secs + '초). 페이지를 새로고침합니다.');
                                location.reload();
                            } else {
                                setTimeout(poll, 8000);
                            }
                        }).fail(function(){ setTimeout(poll, 8000); });
                    })();
                });
            });
        });

        document.querySelectorAll('.ktai-ba-view').forEach(function(btn){
            btn.addEventListener('click', function(){
                const appId = this.dataset.appId;
                jQuery.post(ajaxurl, {action:'ktai_ba_get_draft', nonce:nonce, app_id:appId}, function(res){
                    if (!res.success) { alert(res.data); return; }
                    const d = res.data;
                    document.getElementById('ktai-ba-title').value = d.title || '';
                    document.getElementById('ktai-ba-stitle').value = d.stitle || '';
                    document.getElementById('ktai-ba-keyword').value = d.keyword || '';
                    document.getElementById('ktai-ba-section2').value = d.section2 || '코리안 브랜드 대상';
                    document.getElementById('ktai-ba-body').value = d.body || '';
                    document.getElementById('ktai-ba-appid').value = appId;
                    document.getElementById('ktai-ba-modal').style.display = 'block';
                });
            });
        });

        document.querySelectorAll('.ktai-ba-publish').forEach(function(btn){
            btn.addEventListener('click', function(){
                document.querySelector('.ktai-ba-view[data-app-id="'+this.dataset.appId+'"]').click();
            });
        });

        document.getElementById('ktai-ba-do-publish').addEventListener('click', function(){
            const appId = document.getElementById('ktai-ba-appid').value;
            if (!confirm('코리안투데이에 기사를 송출합니다.\n\n📌 보류기사로 등록되어 외부 노출은 차단됩니다.\n본사 admin 검수 후 정식 게재(외부 공개)됩니다.\n\n계속할까요?')) return;
            const btn = this;
            const originalText = '📤 코리안투데이 송출 (보류기사로)';
            btn.disabled = true; btn.textContent = '송출 중...';
            const data = {
                action: 'ktai_ba_publish', nonce: nonce, app_id: appId,
                title: document.getElementById('ktai-ba-title').value,
                stitle: document.getElementById('ktai-ba-stitle').value,
                keyword: document.getElementById('ktai-ba-keyword').value,
                section2: document.getElementById('ktai-ba-section2').value,
                body: document.getElementById('ktai-ba-body').value,
            };
            jQuery.post(ajaxurl, data, function(res){
                if (res.success) {
                    alert(res.data && res.data.queued ? '✅ 송출 접수 — 상장 2장·상패(55만 원 이상)·엠블럼을 붙여 1~2분 안에 새 사이트 보류기사로 들어갑니다.\n끝나면 텔레그램으로 알려 드려요.' : ('✅ 송출 완료\nURL: ' + res.data.post_url));
                    location.reload();
                } else {
                    const msg = (typeof res.data === 'string') ? res.data : (res.data && res.data.message ? res.data.message : '실패');
                    alert('❌ 송출 실패\n\n' + msg);
                    btn.disabled = false; btn.textContent = originalText;
                }
            }).fail(function(xhr){
                alert('❌ 서버 통신 실패 (HTTP ' + xhr.status + ')\n\n' + (xhr.responseText || '').substring(0, 300));
                btn.disabled = false; btn.textContent = originalText;
            });
        });
    })();
    </script>
    <?php
}

/**
 * 권한 헬퍼 — 현재 user가 해당 신청을 처리할 권한이 있는가
 * - super-admin: 모든 신청 OK
 * - 일반 admin: 본인 지부 sub-site에서 자기 지부의 referrer_slug 신청만
 */
/** 2026-11-14 본사에 보낸 기사가 실제로 공개됐는지 — 공개됐으면 기사 주소(한 번 확인되면 신청 기록에 적어 둠), 아니면 '' (5분 동안 다시 묻지 않음) */
function ktai_ba_live_url($app_id, $details) {
    $a = $details['ktai_article'] ?? array();
    $url = (string) ($a['post_url'] ?? '');
    if ($url === '') return '';
    if (preg_match('#^https://www\.thekorean\.today/\d+/?$#', $url)) return $url;
    $pid = (int) ($a['publish']['post_id'] ?? 0);
    if (!$pid) return '';
    $key = 'ktai_ba_live_' . $pid;
    if (get_transient($key)) return '';
    $r = wp_remote_head('https://www.thekorean.today/?p=' . $pid, array('timeout' => 3, 'redirection' => 0));
    $loc = is_wp_error($r) ? '' : (string) wp_remote_retrieve_header($r, 'location');
    if (!preg_match('#^https://www\.thekorean\.today/\d+/?$#', $loc)) { set_transient($key, 1, 5 * MINUTE_IN_SECONDS); return ''; }
    global $wpdb; $t = $wpdb->base_prefix . 'ktrecruit_applications';
    $d = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT application_details FROM {$t} WHERE id=%d", $app_id)) ?: '{}', true);
    if (is_array($d) && !empty($d['ktai_article'])) { $d['ktai_article']['post_url'] = $loc; $wpdb->update($t, array('application_details' => wp_json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array('id' => $app_id)); }
    return $loc;
}

function ktai_ba_user_owns_app($app_id) {
    if (is_super_admin()) return true;
    if (!$app_id) return false;
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT referrer_slug FROM " . $wpdb->base_prefix . "ktrecruit_applications WHERE id = %d",
        intval($app_id)
    ));
    if (!$row) return false;
    $current_branch = function_exists('wia_kkp_current_branch_slug') ? wia_kkp_current_branch_slug() : '';
    $app_branch = $row->referrer_slug ?: 'main';
    return $current_branch && $current_branch === $app_branch;
}

// ============================================================
// AJAX: 기사 초안 생성 (AI)
// ============================================================
add_action('wp_ajax_ktai_ba_generate', function() {
    if (!current_user_can('edit_posts')) wp_send_json_error('권한 없음');
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_brand_awards')) wp_send_json_error('보안 검증 실패');
    $app_id = intval($_POST['app_id'] ?? 0);
    if (!$app_id) wp_send_json_error('신청 ID 필요');

    // 본인 지부 신청만 처리 (super-admin은 모든 신청 가능)
    if (!ktai_ba_user_owns_app($app_id)) {
        wp_send_json_error('권한 없음 — 본인 지부 신청만 처리할 수 있습니다.');
    }

    // 2026-11-23 처리는 ktai_ba_generate_core() 로 뗐다 — 본사 창구(mu-plugin kt-brandart-hub.php)와 같은 함수·같은 신청별 잠금.
    // 옛 화면의 [기사 생성]은 확인 창이 「다시 만들기」 확인값이라 force=true(초안이 있어도 전처럼 다시 만든다)
    $c = ktai_ba_generate_core($app_id, array(
        'by' => get_current_user_id(), 'blog' => get_current_blog_id(), 'who' => wp_get_current_user()->display_name, 'force' => true, 'src' => 'ajax',
    ));
    if (!empty($c['ok'])) wp_send_json_success($c['data']);
    wp_send_json_error($c['msg']);
});

/** 신청 줄 → [줄, details 배열] (없으면 [null, []]) */
function ktai_ba_row($app_id) {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT id, payment_status, application_details FROM " . $wpdb->base_prefix . "ktrecruit_applications WHERE id=%d AND type='brand_award'", $app_id));
    return array($row, $row ? (json_decode($row->application_details ?: '{}', true) ?: array()) : array());
}
/** 초안 판 번호 — 송출 때 「내가 본 초안」과 지금 초안이 같은지(본사 창구) */
function ktai_ba_draft_rev($draft) {
    $draft = (array) $draft;
    $s = wp_json_encode(array((string) ($draft['title'] ?? ''), (string) ($draft['stitle'] ?? ''), (string) ($draft['keyword'] ?? ''), (string) ($draft['section2'] ?? ''), (string) ($draft['body'] ?? '')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return substr(hash('sha256', $s), 0, 16);
}
function ktai_ba_res($ok, $err = '', $msg = '', $data = null, $extra = array()) { return array_merge(array('ok' => (bool) $ok, 'err' => (string) $err, 'msg' => (string) $msg, 'data' => $data), $extra); }
/** 신청별 잠금(kt-recruit-hub 의 kt_hqc_lock_<id>, 입금 확인과 같은 줄). 창구 파일이 없으면 잠금 없이(null) */
function ktai_ba_lock($app_id) { return function_exists('kt_recruit_hub_lock') ? kt_recruit_hub_lock((int) $app_id) : null; }
function ktai_ba_unlock($app_id, $tok) { if (is_string($tok) && $tok !== '' && function_exists('kt_recruit_hub_unlock')) kt_recruit_hub_unlock((int) $app_id, $tok); }
const KTAI_BA_BUSY = '다른 처리가 진행 중이에요. 잠시 뒤 다시 눌러 주세요';

/**
 * [기사 생성] 핵심 — 옛 화면 AJAX 와 본사 창구가 같이 쓴다(2026-11-23).
 * $o: by(크레딧을 내는 지부 사용자) · blog · who(알림에 보일 이름) · force(초안·송출 기사가 있어도 다시 만들기) · src('ajax'|'hub') · actor(본사 사용자 번호, hub)
 *  - hub 는 늘 대기열(CLI 워커)로만 넣는다(웹 요청 안에서 60~90초 생성을 하지 않게). ajax 는 전처럼 ktai_backend 설정을 따른다.
 *  - 대기열·실행 중이면: ajax 는 전처럼 「이미 대기열」 성공, hub 는 거절(already_queued).
 * @return array ktai_ba_res(): ok·err·msg·data(성공 응답 data)
 */
function ktai_ba_generate_core($app_id, $o = array()) {
    $o += array('by' => 0, 'blog' => 1, 'who' => '', 'force' => false, 'src' => 'ajax', 'actor' => 0);
    $hub = $o['src'] === 'hub';
    $user_id = (int) $o['by']; $blog_id = (int) $o['blog'];
    // 2026-12-04 형 「#885 크레딧 없다고 기사 생성이 안 된다」: 브랜드대상 기사는 손님이 낸 시상비에 들어 있는 본사 일이라 최고관리자가 누를 때는 크레딧을 묻지도 빼지도 않는다(지부장 등은 예전처럼)
    $kt_ba_free = $user_id > 0 && is_super_admin($user_id);
    if (!$kt_ba_free && class_exists('KTAI_Credit_System')) {
        $credits = KTAI_Credit_System::get_credits($user_id);
        if ($credits < 1) return ktai_ba_res(false, 'no_credit', '크레딧이 부족합니다. (보유: ' . $credits . ')');
    }
    $tok = ktai_ba_lock($app_id);
    if ($tok === '') return ktai_ba_res(false, 'busy', KTAI_BA_BUSY);
    try {
        // === CLI 백엔드 모드 === 웹 요청(www-data)은 CLI 를 실행할 수 없으므로 "대기열 등록"만 하고 즉시 응답한다.
        // 실제 생성은 ubuntu 크론 워커(kt-ba-cli-worker.php)가 1분 이내에 수행한다.
        if ($hub || get_site_option('ktai_backend', 'cli') === 'cli') {
            global $wpdb;
            $t = $wpdb->base_prefix . 'ktrecruit_applications';
            list($row, $d) = ktai_ba_row($app_id);
            if (!$row) return ktai_ba_res(false, 'not_found', '신청 정보 없음');
            if ($row->payment_status !== 'paid') return ktai_ba_res(false, 'not_paid', '입금확인 전');
            if (empty($d['press']['highlights'])) return ktai_ba_res(false, 'no_press', '보도자료 정보 없음');   // 2026-11-23 워커가 어차피 실패하는 건을 대기열에 넣지 않게
            if (empty($d['press']['consent'])) return ktai_ba_res(false, 'no_consent', '신청자가 기사 송출에 동의하지 않았습니다.');
            $a = (array) ($d['ktai_article'] ?? array());
            $cur = $a['cli']['status'] ?? '';
            if ($cur === 'queued' || $cur === 'running') {
                if ($hub) return ktai_ba_res(false, 'already_queued', '이미 만드는 중이에요(대기열). 1~2분 뒤 목록을 새로 보세요.');
                return ktai_ba_res(true, '', '', array('message' => '이미 생성 대기열에 있습니다. 잠시 후 [초안 불러오기]를 눌러주세요.'), array('already' => true));
            }
            $ps = $a['publish']['status'] ?? '';
            if ($ps === 'queued' || $ps === 'running') return ktai_ba_res(false, 'publishing', '송출 대기열에 있는 동안은 다시 만들 수 없어요. 송출이 끝난 뒤 해 주세요.');
            if (empty($o['force'])) {
                if (!empty($a['draft'])) return ktai_ba_res(false, 'has_draft', '초안이 이미 있어요. 다시 만들려면 「새로 만들기」에 표시해 주세요(지금 초안은 없어져요).');
                if ($ps === 'done' || !empty($a['post_url'])) return ktai_ba_res(false, 'published', '이미 송출된 기사가 있어요. 한 번 더 만들려면 「새로 만들기」에 표시해 주세요.');
            }
            $d['ktai_article']['cli'] = array(
                'status'       => 'queued',
                'queued_at'    => current_time('mysql'),
                'requested_by' => $user_id,
                'blog_id'      => $blog_id,
                'attempts'     => 0,
            );
            if ($hub) $d['ktai_article']['cli']['hq_actor'] = (int) $o['actor'];
            $wpdb->update($t, array('application_details' => wp_json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array('id' => $app_id));

            ktai_ba_notify('🧾 브랜드대상 기사 생성 대기열 등록', array(
                '신청번호' => '#' . $app_id,
                '작업자'   => $o['who'],
                '처리'     => 'CLI 워커가 1분 이내 생성 — 완료 시 별도 알림',
            ), array('silent' => true));

            return ktai_ba_res(true, '', '', array('message' => '생성 요청을 접수했습니다. 1~2분 뒤 [초안 불러오기]를 눌러주세요.'), array('queued' => true));
        }

        $result = ktai_ba_build_and_generate($app_id);
        if (is_wp_error($result)) {
            ktai_ba_notify('⚠️ 브랜드대상 기사 초안 생성 실패', array(
                '신청번호' => '#' . $app_id,
                '오류'     => $result->get_error_message(),
                '작업자'   => $o['who'],
            ), array('url' => admin_url('admin.php?page=kt-article-ai-brand-awards')));
            return ktai_ba_res(false, 'failed', $result->get_error_message());
        }

        if (!$kt_ba_free && class_exists('KTAI_Credit_System')) {
            KTAI_Credit_System::use_credit($user_id, $blog_id);
        }

        ktai_ba_notify('📝 브랜드대상 기사 초안 생성 완료 — 검토 후 송출', array(
            '신청번호' => '#' . $app_id,
            '작업자'   => $o['who'],
            '다음 단계' => '초안 검토 → 송출 (본사 보류함 등록)',
        ), array('url' => admin_url('admin.php?page=kt-article-ai-brand-awards'), 'silent' => true));

        return ktai_ba_res(true, '', '', $result);
    } finally {
        ktai_ba_unlock($app_id, $tok);
    }
}

// AJAX: 초안 불러오기
add_action('wp_ajax_ktai_ba_get_draft', function() {
    if (!current_user_can('edit_posts')) wp_send_json_error('권한 없음');
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_brand_awards')) wp_send_json_error('보안 검증 실패');
    $app_id = intval($_POST['app_id'] ?? 0);
    if (!ktai_ba_user_owns_app($app_id)) {
        wp_send_json_error('권한 없음 — 본인 지부 신청만 조회 가능');
    }
    global $wpdb;
    $app = $wpdb->get_row($wpdb->prepare("SELECT application_details FROM " . $wpdb->base_prefix . "ktrecruit_applications WHERE id=%d", $app_id));
    if (!$app) wp_send_json_error('신청 정보 없음');
    $details = json_decode($app->application_details ?: '{}', true);
    $draft = $details['ktai_article']['draft'] ?? null;
    if (!$draft) wp_send_json_error('초안이 없습니다. 먼저 기사 생성을 실행하세요.');
    wp_send_json_success($draft);
});

// AJAX: 송출
/**
 * 송출 1회로 기록 (2026-09-19)
 *
 * 왜 수동 기록이 필요한가:
 *   송출 3회는 "수상 기사 3건"이 아니다. 고객이 알릴 일이 생겼을 때(신제품·수상·행사 등)
 *   원하는 시점에 원하는 요구사항을 넣어 쓰는 횟수다. 그런 이슈 기사는 수상 섹션
 *   (sc296 + 시상명)에 들어가지 않아 RSS 자동 집계에 잡히지 않는다.
 *   → 관리자가 여기서 직접 기록해야 잔여 횟수가 맞는다.
 *
 * article_quota.manual 에 쌓는다. history(자동 집계)와 분리해 두어야
 * ~/scripts/kt-ba-reconcile-quota.php 를 다시 돌려도 지워지지 않는다.
 */
add_action('wp_ajax_ktai_ba_record_dispatch', function() {
    check_ajax_referer('ktai_brand_awards', 'nonce');
    if (!current_user_can('edit_posts')) {
        wp_send_json_error(array('message' => '권한이 없습니다.'));
    }

    global $wpdb;
    $table  = $wpdb->base_prefix . 'ktrecruit_applications';
    $app_id = (int) ($_POST['app_id'] ?? 0);
    $uid    = preg_replace('/\D/', '', (string) ($_POST['uid'] ?? ''));
    $title  = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
    $award  = sanitize_text_field(wp_unslash($_POST['award'] ?? ''));
    $date   = sanitize_text_field(wp_unslash($_POST['date'] ?? ''));
    $memo   = sanitize_text_field(wp_unslash($_POST['memo'] ?? ''));

    if (!$app_id || $uid === '' || $title === '') {
        wp_send_json_error(array('message' => '입력값이 올바르지 않습니다.'));
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $date = current_time('Y-m-d'); }

    // 2026-11-23 처리는 ktai_ba_record_core() 로 뗐다 — 본사 창구와 같은 함수·같은 잠금
    $c = ktai_ba_record_core($app_id, array('uid' => $uid, 'title' => $title, 'award' => $award, 'date' => $date, 'memo' => $memo), array('by' => get_current_user_id()));
    if (empty($c['ok'])) wp_send_json_error(array('message' => $c['msg']));
    wp_send_json_success($c['data']);
});

/**
 * [송출 1회로 기록] 핵심 — 값 확인(uid 숫자·제목·날짜)은 부르는 쪽이 끝낸 뒤. $in: uid·title·award·date·memo, $o: by(지부 사용자) · actor(본사 사용자, hub)
 * @return array ktai_ba_res(): data = ['message','used','left']
 */
function ktai_ba_record_core($app_id, $in, $o = array()) {
    global $wpdb;
    $o += array('by' => 0, 'actor' => 0);
    $table = $wpdb->base_prefix . 'ktrecruit_applications';
    $uid = (string) $in['uid']; $title = (string) $in['title']; $award = (string) $in['award']; $date = (string) $in['date']; $memo = (string) $in['memo'];
    $tok = ktai_ba_lock($app_id);
    if ($tok === '') return ktai_ba_res(false, 'busy', KTAI_BA_BUSY);
    try {
        $row = $wpdb->get_row($wpdb->prepare("SELECT application_details FROM $table WHERE id = %d", $app_id));
        if (!$row) return ktai_ba_res(false, 'not_found', '신청 정보를 찾을 수 없습니다.');

        $d = json_decode($row->application_details ?: '{}', true);
        $q = $d['article_quota'] ?? null;
        if (!$q) return ktai_ba_res(false, 'no_quota', '송출 정원 정보가 없습니다. 먼저 이행 대장 백필을 실행하세요.');

        $manual  = $q['manual'] ?? array();
        $history = $q['history'] ?? array();

        // 같은 기사를 두 번 세지 않는다
        foreach (array_merge($history, $manual) as $x) {
            if ((string) ($x['uid'] ?? '') === $uid) {
                return ktai_ba_res(false, 'dup', '이미 기록된 기사입니다 (uid ' . $uid . ').');
            }
        }

        $total = (int) ($q['total'] ?? 0);
        if (count($history) + count($manual) >= $total) {
            return ktai_ba_res(false, 'full', '남은 송출 횟수가 없습니다.');
        }

        $one = array(
            'uid'          => $uid,
            'url'          => 'https://thekorean.today/sub_read.html?uid=' . $uid,
            'title'        => $title,
            'award'        => $award,
            'date'         => $date,
            'memo'         => $memo,
            'recorded_by'  => (int) $o['by'],
            'recorded_at'  => current_time('mysql'),
        );
        if (!empty($o['actor'])) $one['hq_actor'] = (int) $o['actor'];
        $manual[] = $one;

        $d['article_quota']['manual'] = $manual;
        $wpdb->update($table,
            array('application_details' => wp_json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            array('id' => $app_id));

        $used = count($history) + count($manual);
        $left = max(0, $total - $used);

        ktai_ba_notify('🧾 브랜드대상 송출 1회 기록', array(
            '회사'   => $d['company'] ?? '',
            '기사'   => $title,
            '부문'   => $award,
            '기록 후' => $used . ' / ' . $total . '회 사용 (잔여 ' . $left . '회)',
        ), array('url' => 'https://thekorean.today/sub_read.html?uid=' . $uid, 'url_text' => '기사 보기'));

        return ktai_ba_res(true, '', '', array(
            'message' => '기록했습니다. ' . $used . '/' . $total . '회 사용 (잔여 ' . $left . '회)',
            'used'    => $used, 'left' => $left,
        ));
    } finally {
        ktai_ba_unlock($app_id, $tok);
    }
}

add_action('wp_ajax_ktai_ba_publish', function() {
    if (!current_user_can('edit_posts')) wp_send_json_error('권한 없음');
    if (!wp_verify_nonce($_POST['nonce'] ?? '', 'ktai_brand_awards')) wp_send_json_error('보안 검증 실패');
    $app_id = intval($_POST['app_id'] ?? 0);
    if (!$app_id) wp_send_json_error('신청 ID 필요');

    // === 권한 강화 — super-admin이 아니면 본인 지부(referrer_slug) 신청만 처리 ===
    global $wpdb;
    $app_table = $wpdb->base_prefix . 'ktrecruit_applications';
    $owner_check = $wpdb->get_row($wpdb->prepare(
        "SELECT referrer_slug FROM {$app_table} WHERE id = %d", $app_id
    ));
    if (!$owner_check) wp_send_json_error('신청 정보 없음');
    if (!is_super_admin()) {
        $current_branch = function_exists('wia_kkp_current_branch_slug') ? wia_kkp_current_branch_slug() : '';
        $app_branch = $owner_check->referrer_slug ?: 'main';
        if (!$current_branch || $current_branch !== $app_branch) {
            wp_send_json_error('권한 없음 — 본인 지부(' . esc_html($current_branch ?: '미지정') . ') 신청만 송출 가능합니다. (이 신청 지부: ' . esc_html($app_branch) . ')');
        }
    }

    $title    = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
    $stitle   = sanitize_text_field(wp_unslash($_POST['stitle'] ?? ''));
    $keyword  = sanitize_text_field(wp_unslash($_POST['keyword'] ?? ''));
    $section2 = sanitize_text_field(wp_unslash($_POST['section2'] ?? '코리안 브랜드 대상'));
    $body     = wp_kses_post(wp_unslash($_POST['body'] ?? ''));

    if (empty($title) || empty($body)) wp_send_json_error('제목/본문 필수');

    // 2026-10-28 형: 송출 때 상장 2장·상패(55만 원 이상)·리본 엠블럼(본문 끝 + 메인사진)을 자동으로 붙여 새 사이트 보류기사로 —
    // 옛 길(KTAI_Publish_System → iNS 관리자 로그인)은 iNS 를 닫으면 끊겨 쓰지 않는다. 실제 일은 워커(kt-ba-cli-worker.php, 매분)가 한다. 모듈: brand-awards-package.php
    if (!function_exists('ktai_ba_package_enqueue')) wp_send_json_error('송출 꾸러미 모듈(brand-awards-package.php)이 없습니다');
    // 2026-11-23 처리는 ktai_ba_publish_core() 로 뗐다 — 본사 창구와 같은 함수·같은 잠금. 이미 대기열·초안 없음(이미 송출됨)이면 거절(두 번 송출 막기)
    $q = ktai_ba_publish_core($app_id, array('title' => $title, 'stitle' => $stitle, 'keyword' => $keyword, 'section2' => $section2, 'body' => $body));
    if (empty($q['ok'])) wp_send_json_error($q['msg']);
    wp_send_json_success(array('queued' => true));
});

/**
 * [송출] 핵심 — 고친 초안($job: title·stitle·keyword·section2·body, 이미 sanitize 됨)을 송출 대기열(ktai_ba_package_enqueue)에. 옛 화면 AJAX 와 본사 창구가 같이 쓴다.
 * $o: rev(본사가 본 초안 판 번호 — 주면 지금 초안과 같아야 함) · actor(본사 사용자 번호)
 * 막는 것: 결제 전·동의 없음 · 이미 송출 대기열/송출 중 · 초안 다시 만드는 중 · 초안 없음(송출이 끝나면 워커가 초안을 지운다 = 이미 송출됨) · 판 번호 다름
 * @return array ktai_ba_res()
 */
function ktai_ba_publish_core($app_id, $job, $o = array()) {
    $o += array('rev' => null, 'actor' => 0);
    if (!function_exists('ktai_ba_package_enqueue')) return ktai_ba_res(false, 'no_package', '송출 꾸러미 모듈(brand-awards-package.php)이 없습니다');
    $tok = ktai_ba_lock($app_id);
    if ($tok === '') return ktai_ba_res(false, 'busy', KTAI_BA_BUSY);
    try {
        list($row, $d) = ktai_ba_row($app_id);
        if (!$row) return ktai_ba_res(false, 'not_found', '신청 정보 없음');
        if ($row->payment_status !== 'paid') return ktai_ba_res(false, 'not_paid', '입금확인 전');
        if (empty($d['press']['consent'])) return ktai_ba_res(false, 'no_consent', '신청자가 기사 송출에 동의하지 않았습니다.');
        $a = (array) ($d['ktai_article'] ?? array());
        $ps = $a['publish']['status'] ?? '';
        if ($ps === 'queued' || $ps === 'running') return ktai_ba_res(false, 'already_queued', '이미 송출 대기열에 있어요. 1~2분 뒤 목록을 새로 보세요.');
        $cs = $a['cli']['status'] ?? '';
        if ($cs === 'queued' || $cs === 'running') return ktai_ba_res(false, 'generating', '초안을 다시 만드는 중이에요. 다 만든 뒤 송출해 주세요.');
        if (empty($a['draft'])) return ktai_ba_res(false, 'no_draft', '송출할 초안이 없어요(이미 송출됐을 수 있어요). 목록을 새로 보세요.');
        if (null !== $o['rev'] && !hash_equals(ktai_ba_draft_rev($a['draft']), (string) $o['rev'])) return ktai_ba_res(false, 'rev', '그사이 초안이 바뀌었어요. 초안을 다시 열어 확인한 뒤 송출해 주세요.');
        // 2026-12-24 화면 목록에 없는 시상이면 빈칸으로 넘어와 워커가 세 번 헛돌고 실패했다(#891) → 비었으면 초안의 값, 모르는 이름이면 여기서 바로 알린다
        if (trim((string) ($job['section2'] ?? '')) === '') $job['section2'] = (string) ($a['draft']['section2'] ?? '');
        if (!isset(KTAI_BA_AWARDS[$job['section2']])) return ktai_ba_res(false, 'award', '서브 카테고리를 골라 주세요. (모르는 시상 이름: ' . ($job['section2'] !== '' ? $job['section2'] : '빈칸') . ')');
        if (!empty($o['actor'])) $job['hq_actor'] = (int) $o['actor'];
        $q = ktai_ba_package_enqueue($app_id, $job);
        if (is_wp_error($q)) return ktai_ba_res(false, 'failed', $q->get_error_message());
        return ktai_ba_res(true, '', '', array('queued' => true));
    } finally {
        ktai_ba_unlock($app_id, $tok);
    }
}

/**
 * 보도자료 → 기사 초안 생성
 */
function ktai_ba_build_and_generate($app_id) {
    global $wpdb;
    $table = $wpdb->base_prefix . 'ktrecruit_applications';
    $app = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $app_id));
    if (!$app) return new WP_Error('no_app', '신청 정보 없음');
    if ($app->payment_status !== 'paid') return new WP_Error('not_paid', '입금확인 전');

    $details = json_decode($app->application_details ?: '{}', true);
    $press = $details['press'] ?? array();
    if (empty($press['highlights'])) return new WP_Error('no_press', '보도자료 정보 없음');
    if (empty($press['consent'])) return new WP_Error('no_consent', '신청자가 기사 송출에 동의하지 않았습니다.');

    $awards = '';
    if (preg_match('/대상:\s*([^|]+)/', $app->memo ?: '', $m)) $awards = trim($m[1]);
    $award_list = array_map('trim', explode(',', $awards));
    $award_primary = $award_list[0] ?? '코리안 브랜드 대상';

    $company = $details['company'] ?? $app->name;
    $brand   = $details['brand']   ?? $company;
    $representative = $details['representative'] ?? $app->name;
    $industry = $details['industry'] ?? '';

    // 시상별 차별화 가이드 (3대 시상 패턴)
    require_once '/var/www/html/brandawrds/innovation/render.php';
    $award_year = kia_year($details, $details['award_issue_date'] ?? ($app->payment_date ?: ''));
    $award_guides = array(
        '코리안 혁신 대상' => "[시상 톤 가이드]\n- {$award_year} 코리안 혁신 대상 수상. 주최 코리안투데이.\n- 제품·서비스·업무 방식에서 무엇을 바꾸었고 어떤 개선이 있었는지 제출 자료로 설명한다.\n- 고객이 제출하지 않은 수치·특허·기술 인증·시장 최초·과거 수상·심사 점수를 만들지 않는다. AI 인증과 별개인 시상이다.\n",
        '코리안 브랜드 대상' => "[시상 톤 가이드]\n"
            . "- 초점: 브랜드 자체의 시장 인지도, 차별화, 성장 궤적\n"
            . "- 리드: '{$brand}이(가) {$award_year} 코리안 브랜드 대상을 수상했다' 형태로 시작\n"
            . "- 본문: 브랜드 스토리·시장 위치·성장 지표·경쟁 차별점 중심\n"
            . "- 키워드 표준: 코리안 브랜드 대상, {$brand}, {$industry}, 브랜드 가치, 시장 인지도\n"
            . "- 공신력 반영: 코리안 브랜드 대상은 특허청에 상표로 등록된 공신력 있는 시상이며, 서류·소비자·전문가 심사의 다단계 검증을 거친다는 점을 리드 직후 한 단락으로 자연스럽게 반영(등록번호는 노출하지 말 것). 주최가 코리안투데이임이 본문에 한 번 드러나게 할 것.\n",
        '소비자 만족도 대상' => "[시상 톤 가이드]\n"
            . "- 초점: 소비자 평가, 만족도 지수, 신뢰, 서비스 품질\n"
            . "- 리드: '{$company}이(가) {$award_year} 소비자 만족도 대상을 수상했다' 형태로 시작\n"
            . "- 본문: 고객 경험·서비스 정책·신뢰 사례·향후 서비스 개선 계획 중심\n"
            . "- 키워드 표준: 소비자 만족도 대상, {$company}, {$industry}, 고객 신뢰, 서비스 품질\n"
            . "- 공신력 반영: 소비자 만족도 대상은 실사용 소비자 평가·평가단 검증·전문가 심사를 종합해 선정하는 시상으로, 기업의 일방적 홍보가 아닌 이용자 경험에 근거한다는 점을 리드 직후 한 단락으로 반영. 주최가 코리안투데이임이 본문에 한 번 드러나게 할 것.\n",
        '최고 경영인 대상' => "[시상 톤 가이드]\n"
            . "- 초점: 경영자 리더십, 비전, 의사결정, 인물 성과\n"
            . "- 리드: '{$representative} {$company} 대표가 {$award_year} 최고 경영인 대상을 수상했다' 형태로 시작\n"
            . "- 본문: 리더십 철학·경영 성과·향후 비전·업계 영향력 중심\n"
            . "- 키워드 표준: 최고 경영인 대상, {$representative}, {$company}, 리더십, 경영 비전\n"
            . "- 공신력 반영: 최고 경영인 대상은 코리안투데이가 주관하는 시상으로, 경영 성과·리더십·비전을 다면 평가해 선정한다는 점을 리드 직후 한 단락으로 반영. 외부 인증번호·등록번호 등 사실이 아닌 근거는 절대 만들지 말 것.\n",
    );
    $guide = $award_guides[$award_primary] ?? '';
    // 2026-11-25 형: KAITRUST AI 확인·인증도 브랜드대상처럼 기사 보도 무료 — 다만 「수상」 기사가 아니다(발급 = KAITRUST, 민간 자율 확인·인증)
    $kt_is_ai = in_array($award_primary, array('AI 기술 제품 확인', 'AI 전문기업 확인', 'AI 사업 인증', 'AI 기술 인증'), true);
    if ($kt_is_ai) {
        $kt_verb = (false !== mb_strpos($award_primary, '인증')) ? '인증을 받았다' : '확인을 받았다';
        $guide = "[AI 확인·인증 기사 가이드 — 이 기사는 '수상' 기사가 아니다]\n"
            . "- 리드: '{$company}이(가) KAITRUST(한국인공지능진흥협회)의 「{$award_primary}」 {$kt_verb}' 형태로 시작. '수상'·'대상'·'시상'·'선정됐다' 같은 낱말은 쓰지 말 것.\n"
            . "- 반드시 넣을 한 단락: 이 제도는 KAITRUST가 제출 자료를 심사해 발급하는 민간 자율 확인·인증이며 정부 공인 인증이 아니고, 과학기술정보통신부 「인공지능 제품·서비스 확인제」와는 별개의 제도라는 점.\n"
            . "- 금지: 제품의 성능·효과·안전을 보증한다는 표현, '국가 인증'·'정부 인증'·'공인'·'국내 최초'·'유일' 같은 표현, 의뢰자가 적지 않은 수치·이력.\n"
            . "- 본문: 무엇에 AI가 어떻게 쓰이는지(의뢰자가 적은 범위 안에서만), 제3자가 자료를 심사해 확인했다는 의미, 유효기간 2년과 발급번호로 kaitrust.ai 에서 진위를 조회할 수 있다는 점 한 문장.\n"
            . "- 키워드 표준: {$award_primary}, {$company}, {$brand}, KAITRUST, AI 확인·인증\n";
    }
    // 2026-11-03 형(백창희 지부장 제안): 개인 수상자(작가·시인 등)는 기업 문법으로 쓰지 않는다 — 「이선영 대표」·「마주친 승강기가 수상」 같은 오류 방지
    $is_person = function_exists('ktrecruit_award_kind') && ktrecruit_award_kind($details) === 'person' && $award_primary !== '최고 경영인 대상';
    // 최고 경영인 대상인데 회사가 따로 없는 개인(사회공헌 활동가 등): 「박규섭 박규섭 대표」 방지
    $nz = function ($v) { return preg_replace('/\s+/u', '', (string) $v); };
    if (!$is_person && $award_primary === '최고 경영인 대상' && function_exists('ktrecruit_award_kind') && ktrecruit_award_kind($details) === 'person'
        && ($nz($company) === '' || $nz($company) === $nz($representative) || $nz($company) === $nz($brand))) {
        $is_person = true;
    }
    if ($kt_is_ai) $is_person = false;   // AI 확인·인증은 늘 기업 문법
    if ($is_person) {
        $same = preg_replace('/\s+/u', '', (string) $brand) === preg_replace('/\s+/u', '', (string) $representative);
        $guide = "[개인 수상자 가이드 — 이 수상자는 기업이 아니라 개인이다]\n"
            . "- 리드: '{$representative} (분야에 맞는 호칭: 작가·시인·화가 등)이(가) {$award_year} {$award_primary}을 수상했다' 형태로 시작. 수상 주체는 반드시 사람({$representative})이다.\n"
            . ($same ? '' : "- '{$brand}'은(는) 수상자의 작품·활동명이다. 작품으로 소개하고(시·책이면 「」로 묶기) 수상 주체나 회사처럼 쓰지 말 것.\n")
            . "- 호칭: '대표', '대표자', 'CEO', '기업', '업체', '고객', '서비스 품질', '제품' 같은 기업 용어를 쓰지 말 것. 처음엔 '{$representative} 작가(또는 시인 등)', 이후 '성+호칭'(예: 이 작가).\n"
            . "- 본문: 창작·활동의 출발점, 작품 세계, 독자·이웃의 반응, 앞으로의 활동 중심.\n"
            . "- 공신력 반영: 이 시상은 코리안투데이가 주최하는 시상으로 서류·전문가 심사를 거친다는 점을 리드 직후 한 단락으로 반영. 등록번호·인증번호 등 근거 없는 사실은 만들지 말 것.\n";
    }

    // AI에 투입할 보도자료 원문 조립
    $release  = "[수상 정보]\n";
    $release .= "- 수상 부문: " . implode(', ', $award_list) . "\n";
    $release .= "- 업종/분야: {$industry}\n";
    if ($is_person) {
        $release .= "- 수상자(개인): {$representative}\n";
        if (!$same) $release .= "- 작품·활동명: {$brand}\n";
    } else {
        $release .= "- 기업명: {$company}\n";
        $release .= "- 브랜드명: {$brand}\n";
        $release .= "- 대표자: {$representative}\n";
    }
    $release .= "- 주최: 코리안투데이 | 후원: WIA(세계인증산업협회), WIA 언론인협회, (주)스마일스토리\n\n";
    if ($kt_is_ai) {
        $kt_nos = implode(', ', array_keys((array) ($details['ai_certs'] ?? array())));
        $release  = "[확인·인증 정보]\n- 종류: " . implode(', ', $award_list) . "\n- 업종/분야: {$industry}\n- 기업명: {$company}\n- 확인·인증 대상(제품·서비스·기술 이름): {$brand}\n- 대표자: {$representative}\n"
            . "- 발급: KAITRUST(한국인공지능진흥협회) — 민간 자율 확인·인증(정부 공인 인증 아님)\n"
            . ($kt_nos !== '' ? "- 발급번호: {$kt_nos} (진위 확인: https://kaitrust.ai/verify/)\n" : '') . "\n";
    }
    if ($guide !== '')                  $release .= $guide . "\n";
    if (!empty($press['title_hint']))   $release .= "[희망 제목 방향]\n{$press['title_hint']}\n\n";
    // 2026-11-12: 신청 동기는 고르는 칸(예 「소비자 브랜드 신뢰」)이라 짧다 — 이걸로 「브랜드 출발점·문제의식」 문단을 쓰라고 하면 AI 가 없는 창업 이야기를 지어낸다(올리브메디 건)
    if (!empty($press['motivation']))   $release .= ( mb_strlen( trim( (string) $press['motivation'] ) ) >= 60
        ? "[신청 동기 — 의뢰자가 적은 내용 범위 안에서만 한 단락으로 반영. 적히지 않은 배경은 만들지 말 것]\n"
        : "[신청 동기(고른 항목) — 참고만. 이 낱말로 브랜드의 출발점·창업 배경·문제의식 문단을 지어내지 말 것]\n" ) . "{$press['motivation']}\n\n";
    if (!empty($press['vision']))       $release .= "[브랜드 비전·계획 — 본문 후반부에서 브랜드 방향성을 진술 형태로 충실히 반영할 것]\n{$press['vision']}\n\n";
    $release .= "[핵심 성과·특징 — 본문 중반 사실 단락으로 펼쳐 쓸 것. 의뢰자가 제공한 수치·근거는 누락 없이 본문에 등장하도록]\n{$press['highlights']}\n\n";
    $release .= ($is_person ? "[수상 소감" : "[대표 소감") . " — 큰따옴표로 직접 인용. 문장을 임의로 잘라내지 말고 핵심 메시지를 모두 인용에 담을 것]\n{$press['ceo_message']}\n\n";
    $release .= "[향후 계획·비전]\n{$press['future_plans']}\n\n";
    if (!empty($press['article_request'])) $release .= "[의뢰자 요청 — 반드시 따를 것(이름 비공개·분량·빼 달라는 내용 등)]\n{$press['article_request']}\n\n";
    // 2026-11-02 형: 우리 기준(블로그·카페 출처 지양)에 맞게 — 블로그·카페 주소와 우리 기사 주소는 「공식 채널」로 내보내지 않음(품질 R_BLOG −2 사례 #601)
    $kt_links = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) ($press['links'] ?? ''))), function ($l) {
        return $l !== '' && !preg_match('#(blog\.|tistory\.com|brunch\.co\.kr|cafe\.|velog\.io|blogspot\.|medium\.com|thekorean\.today|thekoreantoday\.com)#i', $l);
    }));
    if ($kt_links) $release .= "[참고 링크 — 기사 말미에 '브랜드 공식 채널' 형태로 한 줄 자연스럽게 노출]\n" . implode("\n", $kt_links) . "\n";
    $release .= "[주의] 블로그·카페 주소나 「블로그」 출처 문장은 쓰지 마세요.\n";

    // 2026-11-13 형(준공 기념 #696 「내용이 너무 짧다 — 풍성하게」): 지어내지 않고 풍성하게 쓰는 길 = 코리안투데이가 **앞서 실은 기사**를 사실 자료로 준다.
    //   준공 기념은 「기사 속 주인공」이라 확인된 우리 기사(hw.articles: our·ok·match)가 늘 있다. 신청서 「참고 링크」의 우리 기사 주소도 같이 읽는다. 본사 REST 로 본문을 가져온다(3건·건당 2,400자까지).
    $kt_prior = array(); $kt_seen = array();
    foreach ((array) ($details['hw']['articles'] ?? array()) as $ka) {
        if (empty($ka['our']) || empty($ka['ok']) || empty($ka['match']) || empty($ka['id']) || 'www' !== ($ka['kind'] ?? '')) continue;
        $kt_seen[(int) $ka['id']] = 1;
    }
    if (count($kt_seen) < 3 && preg_match_all('#https?://(?:www\.)?thekorean\.today/(?:sub_read\.html\?uid=)?(\d{3,7})\b#', (string) ($press['links'] ?? ''), $km)) {
        foreach ($km[1] as $kuid) {   // 기사번호 → 본사 글 번호(공개 REST 검색: meta 는 못 쓰니 주소를 열어 글 번호를 읽는다)
            $kr = wp_remote_get('https://www.thekorean.today/' . (int) $kuid, array('timeout' => 8));
            if (!is_wp_error($kr) && preg_match('#\bpostid-(\d+)\b#', (string) wp_remote_retrieve_body($kr), $kp)) $kt_seen[(int) $kp[1]] = 1;
            if (count($kt_seen) >= 3) break;
        }
    }
    foreach (array_slice(array_keys($kt_seen), 0, 3) as $kid) {
        $kr = wp_remote_get('https://www.thekorean.today/wp-json/wp/v2/posts/' . (int) $kid . '?_fields=id,date,title,content', array('timeout' => 10));
        $kj = is_wp_error($kr) ? null : json_decode((string) wp_remote_retrieve_body($kr), true);
        if (empty($kj['content']['rendered'])) continue;
        $kb = preg_replace('#<(script|style|figure|table)\b[^>]*>.*?</\1>#is', ' ', (string) $kj['content']['rendered']);
        $kb = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($kb), ENT_QUOTES, 'UTF-8')));
        $kb = preg_replace('/THE KOREAN TODAY × WIA CODE.*$/su', '', $kb);
        if (mb_strlen($kb) < 200) continue;
        $kt_prior[] = '- 보도일 ' . substr((string) ($kj['date'] ?? ''), 0, 10) . ' · 제목 「' . html_entity_decode(wp_strip_all_tags((string) ($kj['title']['rendered'] ?? '')), ENT_QUOTES, 'UTF-8') . "」\n" . mb_substr($kb, 0, 2400);
    }
    if ($kt_prior) $release .= "\n[코리안투데이 앞선 보도 — 사실 자료로 쓸 수 있음]\n"
        . "아래는 코리안투데이가 이 수상자를 앞서 취재해 실은 기사다. 여기 적힌 사실(이력·활동·시설·지도 방식·성과 등)은 본문에 써도 된다.\n"
        . "쓰는 법: 「본지는 ○○○○년 ○월 …라고 보도한 바 있다」처럼 앞선 보도임을 밝히고, 수상자의 걸어온 길·활동 내용을 두세 단락으로 풀어 쓴다. 문장을 그대로 베끼지 말고 새로 쓴다.\n"
        . "의뢰자가 이번에 낸 내용과 숫자·사실이 다르면 **의뢰자가 이번에 낸 내용을 따른다**(앞선 보도의 그 숫자는 쓰지 않는다). 앞선 보도에도 없는 것은 여전히 쓰지 않는다.\n\n"
        . implode("\n\n", $kt_prior) . "\n";

    // 보도자료 첨부 파일 텍스트 추출 (txt/pdf/docx만 자동 추출, hwp는 수동)
    $doc = $press['doc'] ?? null;
    if (!empty($doc) && !empty($doc['file']) && file_exists($doc['file'])) {
        $extracted = ktai_extract_doc_text($doc['file'], $doc['ext']);
        if ($extracted !== '') {
            $extracted = mb_substr($extracted, 0, 8000);
            $release .= "\n[첨부 보도자료 본문 (의뢰인 제공)]\n" . $extracted . "\n";
        }
    }

    // 생성
    $blog_id = get_current_blog_id();
    $blog_name = '코리안투데이';
    $GLOBALS['ktai_key_ctx'] = 'brand';   // 브랜드대상 전용 키(있으면) — 2026-10-29
    $generated = KTAI_AI_Generator::generate_article($release, $blog_id, $blog_name);
    if (is_wp_error($generated)) { unset($GLOBALS['ktai_key_ctx']); return $generated; }
    if (empty($generated['success'])) {
        unset($GLOBALS['ktai_key_ctx']);
        return new WP_Error('ai_fail', $generated['error'] ?? 'AI 생성 실패');
    }

    $meta = $generated['meta'] ?? array();
    $html = $generated['html'] ?? '';

    // 본문 분량 안전망 — 1,500자 미만이면 자동 확장 (마커 보존)
    $strip_for_count = function($h) {
        return mb_strlen(preg_replace('/\s+/u', '', preg_replace('/\[IMG\d+_PLACEHOLDER\]/', '', strip_tags($h))));
    };
    $body_chars = $strip_for_count($html);
    // 2026-11-12 형(올리브메디 건): 수상 기사는 분량을 채우려고 「업종 일반 동향·정책 배경·해외 비교·관전 포인트」 단락을 덧붙이지 않는다 — 의뢰자가 내지 않은 말이 의뢰자 기사에 실렸다.
    //   자료가 아주 빈약해 300자도 안 될 때만 예전 안전망을 쓴다(그 경우는 데스크가 어차피 손본다).
    if ($body_chars < 300 && method_exists('KTAI_AI_Generator', 'expand_to_target')) {
        $title_for_expand = $meta['title'] ?? ($press['title_hint'] ?: ($award_primary . ' — ' . $brand));
        $expanded = KTAI_AI_Generator::expand_to_target($html, $title_for_expand, 1500);
        if (is_string($expanded) && $strip_for_count($expanded) > $body_chars) {
            $html = $expanded;
        }
    }
    unset($GLOBALS['ktai_key_ctx']);

    $section2_ai = $meta['section2'] ?? '';
    $award_whitelist = array('코리안 브랜드 대상','최고 경영인 대상','소비자 만족도 대상', '코리안 혁신 대상');
    $section2 = in_array($section2_ai, $award_whitelist, true) ? $section2_ai
              : (in_array($award_primary, $award_whitelist, true) ? $award_primary : '코리안 브랜드 대상');
    if ($kt_is_ai) $section2 = $award_primary;   // AI 확인·인증: 송출 꾸러미가 본사 섹션 「AI 인증」·기자명 「KAITRUST AI 인증 심의위원회」로 보낸다(brand-awards-package.php)

    $draft = array(
        'title'    => $meta['title']    ?: ($press['title_hint'] ?: ($award_primary . ' — ' . $brand)),
        'stitle'   => $meta['stitle']   ?? '',
        'keyword'  => $meta['keywords'] ?: ($award_primary . ',' . $brand . ',' . $industry),
        'body'     => $html,
        'section'  => 'sc296:WIA',
        'section2' => $section2,
    );

    $details['ktai_article']['draft'] = $draft;
    $details['ktai_article']['generated_at'] = current_time('mysql');
    $wpdb->update($table, array('application_details' => wp_json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array('id' => $app_id));

    return array('message' => '초안 생성 완료');
}

/**
 * 보도자료 첨부 파일에서 텍스트 추출
 * - txt: 그대로 읽음
 * - pdf: pdftotext 명령
 * - docx: ZipArchive로 word/document.xml 파싱
 * - hwp/hwpx/doc: 자동 추출 미지원 (어드민이 수동 입력)
 */
function ktai_extract_doc_text($file_path, $ext) {
    if (!file_exists($file_path) || !is_readable($file_path)) return '';
    $ext = strtolower($ext);

    if ($ext === 'txt') {
        $raw = @file_get_contents($file_path);
        if ($raw === false) return '';
        // BOM 제거
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
        return trim($raw);
    }

    if ($ext === 'pdf') {
        $bin = '/usr/bin/pdftotext';
        if (!is_executable($bin)) return '';
        $tmp = tempnam(sys_get_temp_dir(), 'ktai_pdf_') . '.txt';
        $cmd = escapeshellcmd($bin) . ' -layout ' . escapeshellarg($file_path) . ' ' . escapeshellarg($tmp) . ' 2>/dev/null';
        @exec($cmd, $out, $rc);
        $text = ($rc === 0 && file_exists($tmp)) ? @file_get_contents($tmp) : '';
        @unlink($tmp);
        return trim((string)$text);
    }

    if ($ext === 'docx') {
        if (!class_exists('ZipArchive')) return '';
        $zip = new ZipArchive();
        if ($zip->open($file_path) !== true) return '';
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if (!$xml) return '';
        // <w:t> 텍스트 노드만 추출, <w:p> 단락 사이 줄바꿈
        $xml = preg_replace('#</w:p>#', "\n", $xml);
        $xml = strip_tags($xml);
        $xml = html_entity_decode($xml, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // 연속 공백 정리
        $xml = preg_replace("/[ \t]+/", ' ', $xml);
        $xml = preg_replace("/\n{3,}/", "\n\n", $xml);
        return trim($xml);
    }

    // hwp/hwpx/doc: 자동 추출 미지원
    return '';
}
