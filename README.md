# KT Article AI - 기사생성 AI 플러그인

## 📋 개요
보도자료를 SEO 최적화된 뉴스 기사로 자동 변환하는 WordPress 플러그인

**개발일:** 2025년 12월 19일  
**개발자:** Claude & SmileStory Inc.

---

## 🎯 주요 기능

### 입력
- 텍스트 붙여넣기 (한글 파일 Ctrl+V)
- PDF 업로드 (자동 텍스트 추출)

### AI 처리
- 해당 지부 기사 패턴 분석
- 5W1H 원칙 준수
- 1500자 이상 작성
- SEO 최적화

### 출력
- **TXT 버전**: 제목, 본문, SEO 정보
- **HTML 버전**: 인라인 스타일 적용

---

## 💰 크레딧 시스템

| 플랜 | 가격 | 건수 |
|------|------|------|
| 맛보기 | 1,000원 | 5건 |
| 기본 | 3,000원 | 30건 |
| 실속 | 10,000원 | 100건 |

---

## 📁 파일 구조

```
kt-article-ai/
├── kt-article-ai.php           # 메인 플러그인
├── includes/
│   ├── admin-page.php          # UI
│   ├── ajax-handler.php        # AJAX
│   ├── ai-generator.php        # AI 호출 (Gemini)
│   ├── pattern-analyzer.php    # 기사 패턴 분석
│   └── credit-system.php       # 크레딧 관리
└── assets/
    ├── js/article-generator.js
    └── css/article-generator.css
```

---

## ⚙️ 설정

1. 플러그인 네트워크 활성화
2. `크레딧 관리` 메뉴에서 Gemini API 키 설정
3. 사용자별 크레딧 충전

---

## 📜 라이선스

Copyright © 2025 The Korean Today / SmileStory Inc.
