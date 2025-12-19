<?php
if (!defined('ABSPATH')) exit;

/**
 * 기사 생성 페이지
 */
function ktai_admin_page() {
    $current_user = wp_get_current_user();
    $credits = KTAI_Credit_System::get_credits($current_user->ID);
    $blog_name = get_bloginfo('name');
    ?>
    <div class="wrap ktai-wrap">
        <h1>✨ AI 기사생성</h1>
        
        <div class="ktai-header-info">
            <div class="ktai-credit-display">
                <span class="credit-icon">🎫</span>
                <span class="credit-label">남은 크레딧:</span>
                <span class="credit-count" id="credit-count"><?php echo $credits; ?></span>건
                <a href="#" class="buy-credits-btn" onclick="ktaiShowPurchase()">+ 충전하기</a>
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
                            <div class="ktai-hwp-info">
                                <p>💡 <strong>한글 파일 사용 방법:</strong></p>
                                <ol>
                                    <li>한글 파일을 열고 <strong>Ctrl+A</strong>로 전체 선택</li>
                                    <li><strong>Ctrl+C</strong>로 복사</li>
                                    <li>왼쪽 "텍스트 붙여넣기" 탭에서 <strong>Ctrl+V</strong>로 붙여넣기</li>
                                </ol>
                            </div>
                        </div>
                        
                        <div class="ktai-generate-btn-wrap">
                            <button id="generate-btn" class="ktai-generate-btn" onclick="ktaiGenerate()">
                                <span class="btn-icon">🚀</span>
                                <span class="btn-text">기사 생성하기</span>
                                <span class="btn-credit">(1 크레딧)</span>
                            </button>
                        </div>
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
                            <div class="ktai-output-content active" id="output-txt">
                                <pre id="result-txt"></pre>
                            </div>
                            <div class="ktai-output-content" id="output-html">
                                <div id="result-html-preview"></div>
                                <textarea id="result-html-code" style="display:none;"></textarea>
                            </div>
                            
                            <div class="ktai-copy-btns">
                                <button class="ktai-copy-btn" onclick="ktaiCopy('txt')">📋 TXT 복사</button>
                                <button class="ktai-copy-btn" onclick="ktaiCopy('html')">📋 HTML 복사</button>
                            </div>
                        </div>
                        
                        <div id="output-empty">
                            <div class="empty-icon">📰</div>
                            <p>보도자료를 입력하고 "기사 생성하기" 버튼을 클릭하세요</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- 크레딧 구매 모달 -->
        <div id="purchase-modal" class="ktai-modal" style="display:none;">
            <div class="ktai-modal-content">
                <div class="ktai-modal-header">
                    <h3>🎫 크레딧 충전</h3>
                    <button class="ktai-modal-close" onclick="ktaiClosePurchase()">×</button>
                </div>
                <div class="ktai-modal-body">
                    <div class="ktai-plans">
                        <div class="ktai-plan" data-plan="trial">
                            <div class="plan-name">맛보기</div>
                            <div class="plan-price">1,000원</div>
                            <div class="plan-credits">5건</div>
                            <div class="plan-per">건당 200원</div>
                        </div>
                        <div class="ktai-plan recommended" data-plan="basic">
                            <div class="plan-badge">추천</div>
                            <div class="plan-name">기본</div>
                            <div class="plan-price">3,000원</div>
                            <div class="plan-credits">30건</div>
                            <div class="plan-per">건당 100원</div>
                        </div>
                        <div class="ktai-plan" data-plan="pro">
                            <div class="plan-name">실속</div>
                            <div class="plan-price">10,000원</div>
                            <div class="plan-credits">100건</div>
                            <div class="plan-per">건당 100원</div>
                        </div>
                    </div>
                    <div class="ktai-payment-info">
                        <p>💳 결제 문의: <strong>본사</strong></p>
                        <p>📞 연락처 또는 이메일로 문의해주세요</p>
                    </div>
                </div>
            </div>
        </div>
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
        <div class="card" style="padding:20px;">
            <h2>📊 크레딧 현황</h2>
            <table class="wp-list-table widefat fixed striped">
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
            </table>
        </div>
    </div>
    <?php
}
