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
});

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
