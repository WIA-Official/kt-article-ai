<?php
if (!defined('ABSPATH')) exit;

/**
 * 기사 생성 페이지
 */
function ktai_admin_page() {
    $current_user = wp_get_current_user();
    $credits = KTAI_Credit_System::get_credits($current_user->ID);
    
    // 결제 성공 메시지 확인
    $payment_success = get_transient('ktai_payment_success_' . $current_user->ID);
    if ($payment_success) {
        delete_transient('ktai_payment_success_' . $current_user->ID);
        echo '<div class="notice notice-success is-dismissible" style="margin: 20px 0;"><p>🎉 <strong>' . $payment_success . '크레딧</strong>이 충전되었습니다!</p></div>';
        // 크레딧 다시 조회
        $credits = KTAI_Credit_System::get_credits($current_user->ID);
    }
    $blog_name = get_bloginfo('name');
    ?>
    <div class="wrap ktai-wrap">
        <h1>✨ AI 기사생성</h1>
        
        <div class="ktai-header-info">
            <div class="ktai-credit-display">
                <span class="credit-icon">🎫</span>
                <span class="credit-label">남은 크레딧:</span>
                <span class="credit-count" id="credit-count"><?php echo $credits; ?></span>건 송출 가능
                <span style="color:#fff;font-size:14px;font-weight:600;opacity:0.95;">(≈ <?php echo round($credits / 3, 1); ?> 크레딧)</span>
                <a href="#" class="buy-credits-btn" onclick="ktaiShowPurchase()">+ 충전하기</a>
            </div>
            <div class="ktai-header-notice" style="text-align:center;margin:14px 0;padding:14px 22px;background:linear-gradient(135deg,#fff5e6 0%,#fff 100%);border-left:4px solid #d4a85c;border-radius:6px;font-size:15px;line-height:1.7;color:#7a5a1c;">
                ✨ <strong>보도자료 한 장이 코리안투데이 정식 기사로</strong> — 30초 안에, <span style="white-space:nowrap">본사 송출까지 ✨</span><br>
                <span style="font-size:13px;color:#999;">편집국 부장의 30년 데스킹 + AI 비전이 격을 만든다</span>
            </div>
            <div class="ktai-blog-name">
                📰 <?php echo esc_html($blog_name); ?>
            </div>
        </div>
        
        <div class="ktai-main-container">
            <!-- 입력 영역 -->
            <div class="ktai-input-section">
                <div class="ktai-card">
                    <div class="ktai-card-header">
                        <h2>📄 보도자료 입력</h2>
                    </div>
                    <div class="ktai-card-body">
                        <div class="ktai-input-tabs">
                            <button class="ktai-tab active" data-tab="text">텍스트 붙여넣기</button>
                            <button class="ktai-tab" data-tab="pdf">PDF 업로드</button>
                            <button class="ktai-tab" data-tab="hwp">한글(HWP) 드래그</button>
                        </div>
                        
                        <div class="ktai-tab-content active" id="tab-text">
                            <textarea id="press-release-text" placeholder="보도자료 내용을 여기에 붙여넣으세요...&#10;&#10;Ctrl+V로 한글 파일 내용을 직접 붙여넣기 할 수 있습니다."></textarea>
                        </div>
                        
                        <div class="ktai-tab-content" id="tab-pdf">
                            <div class="ktai-dropzone" id="pdf-dropzone">
                                <div class="dropzone-icon">📁</div>
                                <p>PDF 파일을 여기에 끌어다 놓거나<br>클릭하여 선택하세요</p>
                                <input type="file" id="pdf-file" accept=".pdf" style="display:none;">
                            </div>
                            <div id="pdf-preview" style="display:none;">
                                <span class="pdf-name"></span>
                                <button class="remove-pdf" onclick="ktaiRemovePDF()">✕</button>
                            </div>
                        </div>
                        
                        <div class="ktai-tab-content" id="tab-hwp">
                            <div class="ktai-dropzone" id="hwp-dropzone">
                                <div class="dropzone-icon">📄</div>
                                <p>한글(HWP) 파일을 여기에 끌어다 놓거나<br>클릭하여 선택하세요</p>
                                <input type="file" id="hwp-file" accept=".hwp,.hwpx" style="display:none;">
                            </div>
                            <div id="hwp-preview" style="display:none;margin-top:10px;">
                                <span class="hwp-name" style="font-weight:600;"></span>
                                <button class="remove-hwp" onclick="ktaiRemoveHWP()" style="margin-left:10px;color:#c0392b;cursor:pointer;background:none;border:none;">✕ 제거</button>
                                <div id="hwp-status" style="margin-top:8px;color:#666;font-size:13px;"></div>
                            </div>
                        </div>
                        
                        <!-- ▶ 본사 송출 카테고리 미리 선택 (의뢰자 폼과 통일된 UX) -->
                        <div style="margin-top:18px;padding:14px 16px;background:#f8f5ee;border-left:4px solid #d4a85c;border-radius:6px;">
                            <div style="font-weight:700;color:#7a5a1c;margin-bottom:10px;font-size:14px;">📌 본사 송출 카테고리 <span style="color:#999;font-weight:400;">(미선택 시 AI가 본문 분석으로 자동 분류)</span></div>
                            <div class="ktai-cat-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                                <select id="ktai-section" style="padding:8px 10px;border:1px solid #ccc;border-radius:4px;font-size:13px;background:#fff;">
                                    <option value="">— 1차 카테고리 (자동) —</option>
                                    <option value="sc15:사회">sc15 — 사회</option>
                                    <option value="sc83:경제">sc83 — 경제</option>
                                    <option value="sc77:K-Culture">sc77 — K-Culture</option>
                                    <option value="sc7:기술">sc7 — 기술</option>
                                    <option value="sc205:환경">sc205 — 환경</option>
                                    <option value="sc232:연예/스포츠">sc232 — 연예/스포츠</option>
                                    <option value="sc445:사람을 듣는다">sc445 — 사람을 듣는다</option>
                                    <option value="sc319:칼럼">sc319 — 칼럼</option>
                                    <option value="sc296:WIA">sc296 — WIA</option>
                                    <option value="sc482:역사는 살아있다">sc482 — 역사는 살아있다</option>
                                </select>
                                <select id="ktai-section2" style="padding:8px 10px;border:1px solid #ccc;border-radius:4px;font-size:13px;background:#fff;" disabled>
                                    <option value="">— 2차 (1차 선택 후) —</option>
                                </select>
                            </div>
                        </div>

                        <div class="ktai-generate-btn-wrap">
                            <button id="generate-btn" class="ktai-generate-btn" onclick="ktaiGenerate()">
                                <span class="btn-icon">🚀</span>
                                <span class="btn-text">기사 생성하기</span>
                                <span class="btn-credit">(1 크레딧)</span>
                            </button>
                        </div>

                        <!-- 1차 → 2차 동적 매핑 -->
                        <script>
                        (function(){
                            // ⚠ 본사 정본(/var/www/korean/categories_ko.json)과 동기화 — 변경 시 둘 다 함께 갱신
                            const SUBMAP = {
                                'sc15:사회':       ['교육 혁신','교육 정책','평생 교육','건강 혁신','정신 건강','복지 정책','사회 정의','시민 참여','통합 치유'],
                                'sc83:경제':       ['국방 산업','글로벌 경제','투자 및 자산관리','금융 기술(FinTech)','경제 정책 및 트렌드'],
                                'sc77:K-Culture':  ['K-Art','K-Pop','K-Book','K-Food','K-Game','K-Wave','K-Trend','K-Drama','K-Movie','K-Travel','K-Beauty','문화 다양성','글로벌 트렌드'],
                                'sc7:기술':        ['빅데이터','양자 컴퓨팅','인공지능(AI)','스타트업 생태계','지속 가능한 기술','모빌리티(전기차, 자율주행)'],
                                'sc205:환경':      ['기후 변화','녹색 기술','환경 정책','생태계 보존','재생 가능 에너지'],
                                'sc232:연예/스포츠': ['연예 뉴스','스포츠 뉴스','셀럽 인터뷰','스포츠 이벤트','영화/드라마 리뷰'],
                                'sc445:사람을 듣는다': ['인물','사람을 듣는다','홍보대사'],
                                'sc296:WIA':       ['AI 최고위 과정','WIA 국제 인증','코리안브랜드대상','WIA 국제자격시험','최고경영인대상','소비자만족도대상','WIA Languages'],
                                'sc319:칼럼':      [],  // 동적 — 기자명 + " 칼럼니스트"
                                'sc482:역사는 살아있다': ['100년 전 오늘','고조선','고구려']
                            };
                            const sec1 = document.getElementById('ktai-section');
                            const sec2 = document.getElementById('ktai-section2');
                            sec1.addEventListener('change', function(){
                                const subs = SUBMAP[this.value] || [];
                                sec2.innerHTML = '<option value="">— 2차 (자동) —</option>' +
                                    subs.map(s => '<option value="' + s + '">' + s + '</option>').join('');
                                sec2.disabled = subs.length === 0;
                            });
                        })();
                        </script>
                    </div>
                </div>
            </div>
            
            <!-- 결과 영역 -->
            <div class="ktai-output-section">
                <div class="ktai-card">
                    <div class="ktai-card-header">
                        <h2>📝 생성된 기사</h2>
                        <div class="ktai-output-tabs">
                            <button class="ktai-out-tab active" data-out="txt">TXT</button>
                            <button class="ktai-out-tab" data-out="html">HTML</button>
                        </div>
                    </div>
                    <div class="ktai-card-body">
                        <div id="output-loading" style="display:none;">
                            <div class="ktai-spinner"></div>
                            <p>AI가 기사를 작성하고 있습니다...</p>
                            <p class="loading-tip">약 30초~1분 소요됩니다</p>
                        </div>
                        
                        <div id="output-result" style="display:none;">
                            <!-- AI 자동 분류 메타 -->
                            <div id="result-meta" style="background:#f8f5ee;border-left:4px solid #d4a85c;padding:14px 18px;margin-bottom:12px;border-radius:4px;font-size:14px;">
                                <div><strong>📌 자동 분류:</strong> <span id="meta-section">-</span> &nbsp;›&nbsp; <span id="meta-section2" style="color:#7a5a1c;font-weight:700;">-</span> <span style="color:#999;">| AI 본문 분석</span></div>
                                <div style="margin-top:6px;"><strong>📰 부제목:</strong> <span id="meta-stitle">-</span></div>
                                <div style="margin-top:6px;"><strong>🔑 키워드:</strong> <span id="meta-keywords">-</span></div>
                            </div>

                            <div class="ktai-output-content active" id="output-txt">
                                <pre id="result-txt"></pre>
                            </div>
                            <div class="ktai-output-content" id="output-html">
                                <div id="result-html-preview"></div>
                                <textarea id="result-html-code" style="display:none;"></textarea>
                            </div>

                            <!-- 사진 업로드 영역 (최대 4장) -->
                            <div id="image-uploads" style="margin-top:18px;padding:16px 18px;border:2px dashed #d4a85c;border-radius:6px;background:#fffaf0;">
                                <div style="font-weight:700;margin-bottom:10px;color:#7a5a1c;">🖼 사진 업로드 (최대 8장 · 선택 사항 · HWP 업로드 시 자동 채움)</div>
                                <div style="color:#888;font-size:13px;margin-bottom:12px;">⚠ 본인/지부 직접 촬영 또는 정부·공공기관 보도자료 사진만 사용. 무단 사용 시 즉시 삭제 + 계약 해지.<br>💡 캡션을 비워두면 <strong>AI 비전이 자동으로 사진을 분석해 캡션을 생성</strong>합니다.</div>
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                                <?php
                                $slots = array();
                                for ($n=1; $n<=8; $n++) $slots[$n] = '사진 ' . array('','①','②','③','④','⑤','⑥','⑦','⑧')[$n] . ' (' . ($n+1) . '번째 단락 뒤)';
                                foreach ($slots as $n => $label):
                                ?>
                                    <div>
                                        <label style="font-weight:600;font-size:13px;"><?php echo $label; ?></label>
                                        <div id="img<?php echo $n; ?>-dropzone" style="border:2px dashed #c3c4c7; border-radius:6px; padding:20px; text-align:center; cursor:pointer; transition:border-color .15s, background-color .15s; margin:6px 0;">
                                            <input type="file" id="img<?php echo $n; ?>-file" accept="image/*" style="display:none;">
                                            <p id="img<?php echo $n; ?>-dropzone-text" style="margin:0;">📎 파일을 여기로 드래그하거나 클릭하여 선택하세요<br><span style="color:#787c82; font-size:12px;">선택된 파일 없음</span></p>
                                        </div>
                                        <input type="text" id="img<?php echo $n; ?>-caption" placeholder="설명 (비워두면 AI 자동 생성)" style="width:100%;padding:6px;font-size:13px;">
                                    </div>
                                <?php endforeach; ?>
                                </div>
                                <div style="margin-top:10px;color:#666;font-size:12px;">캡션 형식: <code>[코리안투데이] 설명 © (본인 기자명)</code></div>
                            </div>

                            <div class="ktai-copy-btns" style="margin-top:18px;">
                                <button class="ktai-copy-btn" onclick="ktaiCopy('txt')">📋 TXT 복사</button>
                                <button class="ktai-copy-btn" onclick="ktaiCopy('html')">📋 HTML 복사</button>
                                <button class="ktai-copy-btn ktai-publish-btn" onclick="ktaiPublishToKT()" style="background:#27ae60;color:#fff;font-weight:700;">🚀 본사 송출하기</button>
                            </div>

                            <!-- 보류 송출 안내 박스 -->
                            <div style="margin-top:14px;padding:12px 16px;background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;font-size:13px;color:#1e3a8a;line-height:1.7;">
                                <strong style="color:#1d4ed8;">📌 송출은 「보류기사」로 등록됩니다 (자정작용)</strong><br>
                                · 본사(thekorean.today)에 글이 올라가지만 <strong>외부 노출은 차단</strong>되어 「보류기사 목록」에 들어갑니다.<br>
                                · 본사 admin이 검수 후 「정식 게재」 버튼을 누르면 외부 공개 + 30분 이내 글로벌(thekoreantoday.com) 자동 미러.<br>
                                · 부적절한 내용·오타는 검수 단계에서 잡히므로 안심하고 송출하세요.
                            </div>

                            <div id="publish-result" style="display:none;margin-top:15px;padding:12px 18px;border-radius:6px;"></div>
                        </div>
                        
                        <div id="output-empty">
                            <div class="empty-icon">📰</div>
                            <p>보도자료를 입력하고 "기사 생성하기" 버튼을 클릭하세요</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            // 사진 업로드 슬롯 드래그앤드롭 (img1 ~ img8)
            for (var ktaiImgN = 1; ktaiImgN <= 8; ktaiImgN++) {
                (function(n) {
                    var $dropzone = $('#img' + n + '-dropzone');
                    var $fileInput = $('#img' + n + '-file');
                    var $dropzoneText = $('#img' + n + '-dropzone-text');
                    if (!$dropzone.length || !$fileInput.length) return;

                    function ktaiImgShowFileName(file) {
                        if (file) {
                            $dropzoneText.html('🖼 <strong>' + file.name + '</strong><br><span style="color:#787c82; font-size:12px;">클릭하거나 다시 드래그하면 변경됩니다</span>');
                        } else {
                            $dropzoneText.html('📎 파일을 여기로 드래그하거나 클릭하여 선택하세요<br><span style="color:#787c82; font-size:12px;">선택된 파일 없음</span>');
                        }
                    }

                    $dropzone.on('click', function() {
                        $fileInput.trigger('click');
                    });

                    $fileInput.on('change', function() {
                        ktaiImgShowFileName(this.files && this.files[0]);
                    });

                    $dropzone.on('dragover dragenter', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        $dropzone.css({ 'border-color': '#2271b1', 'background-color': '#f0f6fc' });
                    });

                    $dropzone.on('dragleave dragend', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        $dropzone.css({ 'border-color': '#c3c4c7', 'background-color': 'transparent' });
                    });

                    $dropzone.on('drop', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        $dropzone.css({ 'border-color': '#c3c4c7', 'background-color': 'transparent' });

                        var dt = e.originalEvent.dataTransfer;
                        if (dt && dt.files && dt.files.length) {
                            var file = dt.files[0];
                            var allowed = /^image\//i;
                            if (!allowed.test(file.type)) {
                                alert('이미지 파일만 업로드할 수 있습니다.');
                                return;
                            }
                            $fileInput[0].files = dt.files;
                            ktaiImgShowFileName(file);
                        }
                    });
                })(ktaiImgN);
            }
        });
        </script>
        
                <!-- 크레딧 구매 모달 -->
        <div id="purchase-modal" class="ktai-modal" style="display:none;">
            <div class="ktai-modal-content">
                <div class="ktai-modal-header">
                    <h3>🎫 크레딧 충전</h3>
                    <button class="ktai-modal-close" onclick="ktaiClosePurchase()">×</button>
                </div>
                <div class="ktai-modal-body">
                    <div class="ktai-plans">
                        <div class="ktai-plan" data-plan="trial" onclick="ktaiSelectPlan('trial')">
                            <div class="plan-name">베이직</div>
                            <div class="plan-price">₩15,000</div>
                            <div class="plan-credits">10 크레딧 / 10건 송출</div>
                            <div class="plan-per">건당 1,500원</div>
                        </div>
                        <div class="ktai-plan recommended" data-plan="basic" onclick="ktaiSelectPlan('basic')">
                            <div class="plan-badge">추천</div>
                            <div class="plan-name">표준</div>
                            <div class="plan-price">₩45,000</div>
                            <div class="plan-credits">30 크레딧 / 30건 송출</div>
                            <div class="plan-per">건당 1,500원</div>
                        </div>
                        <div class="ktai-plan" data-plan="pro" onclick="ktaiSelectPlan('pro')">
                            <div class="plan-name">프로</div>
                            <div class="plan-price">₩75,000</div>
                            <div class="plan-credits">50 크레딧 / 50건 송출</div>
                            <div class="plan-per">건당 1,500원</div>
                        </div>
                    </div>
                    <p style="text-align:center;margin-top:14px;color:#666;font-size:13px;line-height:1.7;">
                        💡 <strong>1 크레딧 = 보도자료 1건 본사 자동 게재</strong><br>
                        🔁 미사용 크레딧 90일간 유효 · 본사 송출·이미지 호스팅 무료 포함
                    </p>
                    <div class="ktai-payment-btn-wrap" style="margin-top: 20px; text-align: center;">
                        <button id="ktai-pay-btn" class="button button-primary button-large" onclick="ktaiProcessPayment()" style="padding: 12px 40px; font-size: 16px;" disabled>
                            👆 위 플랜을 클릭하면 결제 페이지가 열립니다
                        </button>
                    </div>
                    <p style="text-align: center; margin-top: 15px; color: #666; font-size: 12px;">
                        🔒 카드 결제는 보안 결제창에서 진행됩니다 · 카드 정보는 저장되지 않습니다
                    </p>
                </div>
            </div>
        </div>
        
                <script>
        // 본사 송출 (FormData로 사진 첨부 가능)
        function ktaiPublishToKT() {
            var meta = window.ktaiLastMeta || {};
            var title = meta.title || '';
            var stitle = meta.stitle || '';
            // 사용자가 명시 선택한 카테고리 우선, 없으면 AI 자동 분류 결과
            var userSection  = (document.getElementById('ktai-section')  || {}).value || '';
            var userSection2 = (document.getElementById('ktai-section2') || {}).value || '';
            var section  = userSection  || meta.section  || 'sc15:사회';
            var section2 = userSection2 || meta.section2 || '';
            var keyword = meta.keywords || '';
            var html = document.getElementById('result-html-code').value || '';
            var box = document.getElementById('publish-result');
            if (!title || html.length < 100) { alert('제목/본문을 확인해주세요. 먼저 기사 생성을 해주세요.'); return; }

            jQuery.post(ktai_ajax.ajax_url, { action:'ktai_check_kt_creds' }, function(res){
                if (!res.success) { alert(res.data.message || '오류'); return; }
                if (!res.data.ready) {
                    if (confirm('본사 송출 계정이 설정되지 않았습니다.\n프로필에서 본사 admin ID/PW를 먼저 입력해주세요.\n\n프로필 페이지로 이동할까요?')) {
                        window.open(res.data.profile_url, '_blank');
                    }
                    return;
                }
                if (!confirm('본사(thekorean.today)에 [' + section + '] 카테고리로 본인 계정 송출합니다.\n\n📌 보류기사로 등록되어 외부 노출은 차단됩니다.\n본사 admin 검수 후 정식 게재(외부 공개)됩니다.\n\n사진 업로드한 경우 해당 자리에 자동 삽입됩니다.\n진행할까요?')) return;

                var btn = document.querySelector('.ktai-publish-btn');
                btn.disabled = true; btn.textContent = '⏳ 송출 중...';
                box.style.display='block'; box.style.background='#f0f7ff'; box.style.color='#333';
                box.innerHTML = '⏳ 본사에 송출 중입니다...';

                var fd = new FormData();
                fd.append('action', 'ktai_publish_to_kt');
                fd.append('nonce', ktai_ajax.nonce);
                fd.append('title', title);
                fd.append('stitle', stitle);
                fd.append('section', section);
                fd.append('section2', section2);
                fd.append('keyword', keyword);
                fd.append('html', html);
                for (var i = 1; i <= 8; i++) {
                    var fInp = document.getElementById('img'+i+'-file');
                    var cInp = document.getElementById('img'+i+'-caption');
                    if (fInp && fInp.files[0]) {
                        fd.append('image'+i, fInp.files[0]);
                        fd.append('image'+i+'_caption', (cInp && cInp.value) || '');
                    }
                }
                // HWP에서 추출된 이미지 토큰 전달 (사용자가 명시 업로드 안 한 슬롯만 채움)
                if (window.ktaiHwpImages && window.ktaiHwpImages.length) {
                    var slotIdx = 1;
                    window.ktaiHwpImages.forEach(function(im){
                        while (slotIdx <= 8 && document.getElementById('img'+slotIdx+'-file').files[0]) slotIdx++;
                        if (slotIdx <= 8) { fd.append('hwp_img_token_'+slotIdx, im.token); slotIdx++; }
                    });
                }

                jQuery.ajax({
                    url: ktai_ajax.ajax_url, type:'POST', data: fd,
                    processData: false, contentType: false,
                    success: function(r){
                        btn.disabled = false; btn.innerHTML = '🚀 본사 송출하기';
                        if (r.success) {
                            box.style.background='#e8f7ee'; box.style.color='#1b5e20';
                            var visionMsg = (r.data.vision_used > 0) ? ' · 🤖 AI 비전 캡션 ' + r.data.vision_used + '장 자동 생성' : '';
                            var holdMsg = (r.data.hold_applied) ? '<br><span style="color:#1d4ed8;font-weight:600;">📌 보류기사 등록 완료</span> — 본사 admin 검수 후 정식 게재됩니다.' : (r.data.hold_mode ? '<br><span style="color:#dc2626;font-weight:600;">⚠️ 보류 토글 실패</span> — 본사에 정식 노출 중. admin에서 수동 보류 처리 필요' : '');
                            box.innerHTML = '✅ 송출 완료'+visionMsg+'! <a href="'+r.data.url+'" target="_blank" style="font-weight:700;">'+r.data.url+'</a>'+holdMsg;
                        } else {
                            box.style.background='#fdecea'; box.style.color='#a00';
                            box.innerHTML = '❌ ' + (r.data.message || '송출 실패');
                        }
                    },
                    error: function(){ btn.disabled=false; btn.innerHTML='🚀 본사 송출하기'; box.innerHTML='❌ 서버 연결 실패'; }
                });
            });
        }

        function ktaiSelectPlan(plan) {
            // 클릭한 플랜 표시
            document.querySelectorAll('.ktai-plan').forEach(function(el) {
                el.classList.remove('selected');
            });
            document.querySelector('.ktai-plan[data-plan="' + plan + '"]').classList.add('selected');
            
            // 바로 결제 진행
            var planNames = {trial: '맛보기', basic: '기본', pro: '실속'};
            var btn = document.getElementById('ktai-pay-btn');
            btn.disabled = true;
            btn.innerHTML = '⏳ ' + planNames[plan] + ' 결제 페이지 연결 중...';
            
            jQuery.ajax({
                url: ktai_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'ktai_create_checkout',
                    nonce: ktai_ajax.nonce,
                    plan: plan
                },
                success: function(response) {
                    if (response.success && response.data.url) {
                        window.open(response.data.url, '_blank');
                        ktaiClosePurchase();
                        btn.disabled = false;
                        btn.innerHTML = '👆 위 플랜을 클릭하면 결제 페이지가 열립니다';
                    } else {
                        alert('결제 오류: ' + (response.data || '알 수 없는 오류'));
                        btn.disabled = false;
                        btn.innerHTML = '👆 위 플랜을 클릭하면 결제 페이지가 열립니다';
                    }
                },
                error: function() {
                    alert('서버 연결 오류');
                    btn.disabled = false;
                    btn.innerHTML = '👆 위 플랜을 클릭하면 결제 페이지가 열립니다';
                }
            });
        }
        </script>
        
        <style>
        .ktai-plan.selected {
            border: 3px solid #2271b1 !important;
            background: #f0f7ff !important;
            transform: scale(1.02);
        }
        .ktai-plan {
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .ktai-plan:hover {
            transform: scale(1.02);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        </style>
    </div>
    <?php
}

/**
 * 크레딧 관리 페이지 (슈퍼 관리자 전용)
 */
function ktai_credits_admin_page() {
    if (!is_super_admin()) {
        wp_die('접근 권한이 없습니다.');
    }
    
    global $wpdb;
    
    // API 키 저장 처리
    if (isset($_POST['ktai_save_api_key']) && wp_verify_nonce($_POST['ktai_nonce'], 'ktai_save_api')) {
        update_site_option('ktai_gemini_api_key', sanitize_text_field($_POST['gemini_api_key']));
        // 2026-10-29 브랜드대상 전용 키: 붙여 넣었을 때만 바꿈(비워 두면 그대로), '-' 를 넣으면 지움 → 원래 키로
        $bk = trim((string) wp_unslash($_POST['brand_api_key'] ?? ''));
        if ($bk === '-') delete_site_option('ktai_brand_api_key');
        elseif ($bk !== '' && preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,200}$/', $bk)) update_site_option('ktai_brand_api_key', $bk);
        echo '<div class="notice notice-success"><p>API 키가 저장되었습니다.</p></div>';
    }
    
    // 크레딧 추가 처리
    if (isset($_POST['ktai_add_credits']) && wp_verify_nonce($_POST['ktai_nonce'], 'ktai_add_credits')) {
        $user_id = intval($_POST['user_id']);
        $amount = intval($_POST['credit_amount']);
        if ($user_id && $amount > 0) {
            KTAI_Credit_System::add_credits($user_id, $amount, 'admin');
            echo '<div class="notice notice-success"><p>크레딧이 추가되었습니다.</p></div>';
        }
    }
    
    $current_api_key = get_site_option('ktai_gemini_api_key', '');
    
    // 모든 사용자 크레딧 조회
    $table = $wpdb->base_prefix . 'ktai_credits';
    $credits_data = $wpdb->get_results("SELECT * FROM $table ORDER BY updated_at DESC");
    ?>
    <div class="wrap">
        <h1>💰 크레딧 관리</h1>
        
        <!-- API 키 설정 -->
        <div class="card" style="max-width:600px; padding:20px; margin-bottom:20px;">
            <h2>🔑 Gemini API 키 설정</h2>
            <form method="post">
                <?php wp_nonce_field('ktai_save_api', 'ktai_nonce'); ?>
                <table class="form-table">
                    <tr>
                        <th>API 키</th>
                        <td>
                            <input type="password" name="gemini_api_key" value="<?php echo esc_attr($current_api_key); ?>" 
                                   class="regular-text" placeholder="AIza...">
                            <p class="description">
                                <a href="https://aistudio.google.com/apikey" target="_blank">Google AI Studio</a>에서 무료 API 키를 발급받으세요.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th>🏆 브랜드대상 전용 키</th>
                        <td>
                            <input type="password" name="brand_api_key" value="" class="regular-text" placeholder="<?php echo get_site_option('ktai_brand_api_key', '') ? '저장돼 있음 …' . esc_attr(substr(get_site_option('ktai_brand_api_key'), -4)) . ' (바꿀 때만 붙여 넣기)' : 'sk-ant-… (선택)'; ?>" autocomplete="new-password">
                            <p class="description">브랜드대상 기사 생성만 이 키로(콘솔 워크스페이스 koreantoday-awards — 비용이 따로 보임). 비워 두면 위 키를 씀. 지우려면 <code>-</code> 하나 넣고 저장.</p>
                        </td>
                    </tr>
                </table>
                <button type="submit" name="ktai_save_api_key" class="button button-primary">저장</button>
            </form>
        </div>
        
        <!-- 크레딧 추가 -->
        <div class="card" style="max-width:600px; padding:20px; margin-bottom:20px;">
            <h2>➕ 크레딧 추가</h2>
            <form method="post">
                <?php wp_nonce_field('ktai_add_credits', 'ktai_nonce'); ?>
                <table class="form-table">
                    <tr>
                        <th>사용자</th>
                        <td>
                            <select name="user_id" required>
                                <option value="">선택하세요</option>
                                <?php
                                $users = get_users(array('number' => 500));
                                foreach ($users as $user) {
                                    echo '<option value="' . $user->ID . '">' . esc_html($user->display_name) . ' (' . $user->user_email . ')</option>';
                                }
                                ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>크레딧 수</th>
                        <td>
                            <input type="number" name="credit_amount" min="1" value="5" required>
                            <p class="description">맛보기=5, 기본=30, 실속=100</p>
                        </td>
                    </tr>
                </table>
                <button type="submit" name="ktai_add_credits" class="button button-primary">크레딧 추가</button>
            </form>
        </div>
        
        <!-- 현재 크레딧 현황 -->
        <div class="card ktai-credit-status" style="padding:20px;max-width:none;">
            <style>
                /* 크레딧 현황: WP .card 기본 max-width(520px)와 fixed 균등 열폭 때문에 이메일이 글자 단위로 줄바꿈되던 것을 해소(2026-10-09 QA) */
                .ktai-credit-status table{table-layout:auto}
                .ktai-credit-status th:nth-child(1),.ktai-credit-status td:nth-child(1){width:46%;overflow-wrap:anywhere}
                .ktai-credit-status th:nth-child(2),.ktai-credit-status td:nth-child(2){width:10%;white-space:nowrap}
                .ktai-credit-status th:nth-child(3),.ktai-credit-status td:nth-child(3){width:14%;white-space:nowrap}
                .ktai-credit-status th:nth-child(4),.ktai-credit-status td:nth-child(4){white-space:nowrap}
            </style>
            <h2>📊 크레딧 현황</h2>
            <div class="ktai-scroll"><table class="widefat striped">
                <thead>
                    <tr>
                        <th>사용자</th>
                        <th>크레딧</th>
                        <th>플랜</th>
                        <th>마지막 업데이트</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($credits_data): ?>
                        <?php foreach ($credits_data as $row): ?>
                            <?php $user = get_user_by('id', $row->user_id); ?>
                            <tr>
                                <td><?php echo $user ? esc_html($user->display_name . ' (' . $user->user_email . ')') : 'Unknown'; ?></td>
                                <td><strong><?php echo $row->credits; ?></strong></td>
                                <td><?php echo esc_html($row->plan_type); ?></td>
                                <td><?php echo $row->updated_at; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="4">데이터 없음</td></tr>
                    <?php endif; ?>
                </tbody>
            </table></div>
        </div>
    </div>
    <?php
}
