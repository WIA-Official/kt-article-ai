/**
 * KT Article AI - 기사 생성기
 */

jQuery(document).ready(function($) {
    // PDF.js 워커 설정
    if (typeof pdfjsLib !== 'undefined') {
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }
    
    // 탭 전환 (입력)
    $('.ktai-tab').on('click', function() {
        $('.ktai-tab').removeClass('active');
        $(this).addClass('active');
        
        var tabId = $(this).data('tab');
        $('.ktai-tab-content').removeClass('active');
        $('#tab-' + tabId).addClass('active');
    });
    
    // 탭 전환 (출력)
    $('.ktai-out-tab').on('click', function() {
        $('.ktai-out-tab').removeClass('active');
        $(this).addClass('active');
        
        var outId = $(this).data('out');
        $('.ktai-output-content').removeClass('active');
        $('#output-' + outId).addClass('active');
    });
    
    // PDF 드롭존
    var dropzone = document.getElementById('pdf-dropzone');
    if (dropzone) {
        dropzone.addEventListener('click', function() {
            document.getElementById('pdf-file').click();
        });
        
        dropzone.addEventListener('dragover', function(e) {
            e.preventDefault();
            dropzone.classList.add('dragover');
        });
        
        dropzone.addEventListener('dragleave', function() {
            dropzone.classList.remove('dragover');
        });
        
        dropzone.addEventListener('drop', function(e) {
            e.preventDefault();
            dropzone.classList.remove('dragover');
            var file = e.dataTransfer.files[0];
            if (file && file.type === 'application/pdf') {
                handlePDF(file);
            } else {
                alert('PDF 파일만 업로드 가능합니다.');
            }
        });
        
        document.getElementById('pdf-file').addEventListener('change', function(e) {
            if (e.target.files[0]) {
                handlePDF(e.target.files[0]);
            }
        });
    }

    // HWP 드롭존
    var hwpzone = document.getElementById('hwp-dropzone');
    if (hwpzone) {
        hwpzone.addEventListener('click', function(){ document.getElementById('hwp-file').click(); });
        hwpzone.addEventListener('dragover', function(e){ e.preventDefault(); hwpzone.classList.add('dragover'); });
        hwpzone.addEventListener('dragleave', function(){ hwpzone.classList.remove('dragover'); });
        hwpzone.addEventListener('drop', function(e){
            e.preventDefault(); hwpzone.classList.remove('dragover');
            var f = e.dataTransfer.files[0];
            if (f && /\.hwpx?$/i.test(f.name)) handleHWP(f);
            else alert('HWP/HWPX 파일만 가능합니다.');
        });
        document.getElementById('hwp-file').addEventListener('change', function(e){
            if (e.target.files[0]) handleHWP(e.target.files[0]);
        });
    }
});

// HWP 처리 — 서버에 보내서 텍스트 + 임베디드 이미지 추출
function handleHWP(file) {
    var preview = document.getElementById('hwp-preview');
    var status = document.getElementById('hwp-status');
    var nameEl = document.querySelector('#hwp-preview .hwp-name');
    nameEl.textContent = file.name + ' (' + (file.size/1024/1024).toFixed(1) + 'MB)';
    preview.style.display = 'block';
    status.innerHTML = '⏳ HWP 분석 중... (텍스트 + 사진 추출)';
    var fd = new FormData();
    fd.append('action','ktai_extract_hwp');
    fd.append('nonce', ktai_ajax.nonce);
    fd.append('hwp', file);
    jQuery.ajax({
        url: ktai_ajax.ajax_url, type:'POST', data: fd,
        processData:false, contentType:false, timeout: 90000,
        success: function(r){
            if (!r.success) { status.innerHTML = '❌ ' + (r.data.message || '추출 실패'); return; }
            // 본문 텍스트 자동 입력
            document.getElementById('press-release-text').value = r.data.text;
            jQuery('.ktai-tab').removeClass('active');
            jQuery('.ktai-tab[data-tab="text"]').addClass('active');
            jQuery('.ktai-tab-content').removeClass('active');
            jQuery('#tab-text').addClass('active');
            // 사진 자동 채움
            window.ktaiHwpImages = r.data.images || [];
            var imgInfo = '';
            if (r.data.images && r.data.images.length) {
                imgInfo = '<br>🖼 사진 ' + r.data.images.length + '장 자동 추출 — 기사 생성 후 본문 사진 슬롯에 자동 채워집니다.';
                imgInfo += '<div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap;">';
                r.data.images.forEach(function(im){
                    imgInfo += '<img src="'+im.preview+'" style="height:60px;border:1px solid #ddd;border-radius:4px;">';
                });
                imgInfo += '</div>';
            }
            status.innerHTML = '✅ 추출 완료 — 본문 ' + r.data.text_length + '자' + imgInfo;
        },
        error: function(){ status.innerHTML = '❌ 서버 통신 실패'; }
    });
}
function ktaiRemoveHWP() {
    document.getElementById('hwp-file').value = '';
    document.getElementById('hwp-preview').style.display = 'none';
    window.ktaiHwpImages = null;
}

// PDF 처리
function handlePDF(file) {
    var reader = new FileReader();
    reader.onload = function(e) {
        var typedArray = new Uint8Array(e.target.result);
        
        pdfjsLib.getDocument(typedArray).promise.then(function(pdf) {
            var totalPages = pdf.numPages;
            var textContent = '';
            var pagesProcessed = 0;
            
            for (var i = 1; i <= totalPages; i++) {
                pdf.getPage(i).then(function(page) {
                    page.getTextContent().then(function(content) {
                        var pageText = content.items.map(function(item) {
                            return item.str;
                        }).join(' ');
                        textContent += pageText + '\n\n';
                        pagesProcessed++;
                        
                        if (pagesProcessed === totalPages) {
                            document.getElementById('press-release-text').value = textContent.trim();
                            // 텍스트 탭으로 전환
                            jQuery('.ktai-tab').removeClass('active');
                            jQuery('.ktai-tab[data-tab="text"]').addClass('active');
                            jQuery('.ktai-tab-content').removeClass('active');
                            jQuery('#tab-text').addClass('active');
                        }
                    });
                });
            }
            
            // PDF 미리보기 표시
            jQuery('#pdf-dropzone').hide();
            jQuery('#pdf-preview').show().find('.pdf-name').text(file.name);
            
        }).catch(function(error) {
            alert('PDF 파일을 읽는 중 오류가 발생했습니다.');
            console.error(error);
        });
    };
    reader.readAsArrayBuffer(file);
}

// PDF 제거
function ktaiRemovePDF() {
    document.getElementById('pdf-file').value = '';
    jQuery('#pdf-preview').hide();
    jQuery('#pdf-dropzone').show();
}

// 기사 생성
function ktaiGenerate() {
    var pressRelease = document.getElementById('press-release-text').value.trim();
    
    if (!pressRelease || pressRelease.length < 100) {
        alert('보도자료를 100자 이상 입력해주세요.');
        return;
    }
    
    var credits = parseInt(document.getElementById('credit-count').textContent);
    if (credits < 1) {
        alert('크레딧이 부족합니다. 충전 후 이용해주세요.');
        ktaiShowPurchase();
        return;
    }
    
    // UI 업데이트
    jQuery('#output-empty').hide();
    jQuery('#output-result').hide();
    jQuery('#output-loading').show();
    jQuery('#generate-btn').prop('disabled', true);
    
    // AJAX 요청
    jQuery.ajax({
        url: ktai_ajax.ajax_url,
        type: 'POST',
        data: {
            action: 'ktai_generate',
            nonce: ktai_ajax.nonce,
            blog_id: ktai_ajax.blog_id,
            blog_name: ktai_ajax.blog_name,
            press_release: pressRelease
        },
        success: function(response) {
            jQuery('#output-loading').hide();
            jQuery('#generate-btn').prop('disabled', false);
            
            if (response.success) {
                jQuery('#result-txt').text(response.data.txt);
                jQuery('#result-html-preview').html(response.data.html);
                jQuery('#result-html-code').val(response.data.html);
                jQuery('#output-result').show();

                // META 저장 + 화면 표시
                var m = response.data.meta || {};
                window.ktaiLastMeta = m;
                jQuery('#meta-section').text(m.section || '-');
                jQuery('#meta-section2').text(m.section2 || '(미지정)');
                jQuery('#meta-stitle').text(m.stitle || '-');
                jQuery('#meta-keywords').text(m.keywords || '-');

                // 크레딧 업데이트
                jQuery('#credit-count').text(response.data.remaining_credits);
            } else {
                alert(response.data.message || '기사 생성에 실패했습니다.');
                if (response.data.need_credits) {
                    ktaiShowPurchase();
                }
                jQuery('#output-empty').show();
            }
        },
        error: function() {
            jQuery('#output-loading').hide();
            jQuery('#generate-btn').prop('disabled', false);
            jQuery('#output-empty').show();
            alert('서버 오류가 발생했습니다. 다시 시도해주세요.');
        }
    });
}

// 복사 기능
function ktaiCopy(type) {
    var text = '';
    if (type === 'txt') {
        text = document.getElementById('result-txt').textContent;
    } else {
        text = document.getElementById('result-html-code').value;
    }
    
    navigator.clipboard.writeText(text).then(function() {
        alert('클립보드에 복사되었습니다!');
    }).catch(function() {
        // fallback
        var textarea = document.createElement('textarea');
        textarea.value = text;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        alert('클립보드에 복사되었습니다!');
    });
}

// 구매 모달
function ktaiShowPurchase() {
    document.getElementById('purchase-modal').style.display = 'flex';
}

function ktaiClosePurchase() {
    document.getElementById('purchase-modal').style.display = 'none';
}

// 플랜 선택
jQuery(document).ready(function($) {
    $('.ktai-plan').on('click', function() {
        $('.ktai-plan').removeClass('selected');
        $(this).addClass('selected');
    });
});
