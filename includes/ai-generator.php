<?php
if (!defined('ABSPATH')) exit;

/**
 * AI 기사 생성기
 * 내부적으로 Gemini API 사용 (사용자에게 노출 안 됨)
 */
class KTAI_AI_Generator {
    
    // 형님 Gemini API 키 (내부용)
    private static $api_key = 'GEMINI_API_KEY_HERE'; // 나중에 설정
    
    /**
     * 기사 생성
     */
    public static function generate_article($press_release, $blog_id, $blog_name) {
        // 패턴 분석
        $pattern_summary = KTAI_Pattern_Analyzer::get_pattern_summary($blog_id);
        
        // 프롬프트 생성
        $prompt = self::build_prompt($press_release, $pattern_summary, $blog_name);
        
        // Gemini API 호출
        $result = self::call_gemini($prompt);
        
        if (!$result['success']) {
            return $result;
        }
        
        // 결과 파싱
        return self::parse_response($result['content']);
    }
    
    /**
     * 프롬프트 생성 (코리안투데이 본사 송출 포맷 호환)
     */
    private static function build_prompt($press_release, $pattern_summary, $blog_name) {
        $prompt = <<<PROMPT
당신은 "{$blog_name}" 지부 소속 기자입니다. 아래 [보도자료 원문]에 기재된 사실만을 바탕으로 코리안투데이(thekorean.today) 본사에 송출할 뉴스 기사를 재구성합니다.

⚠ 절대 규칙: 보도자료에 없는 인물·기관·날짜·통계·발언을 만들어내지 마세요. 보도자료 내용을 임의로 다른 주제로 바꾸지 마세요.

## 1차 카테고리 + 2차 서브카테고리 자동 분류 (둘 다 반드시 1개씩 선택)

### 1차 카테고리 코드 (SECTION)
- sc15:사회 → 서브: 교육 혁신 / 교육 정책 / 평생 교육 / 건강 혁신 / 정신 건강 / 복지 정책 / 사회 정의 / 시민 참여 / 통합 치유
- sc83:경제 → 서브: 국방 산업 / 글로벌 경제 / 투자 및 자산관리 / 금융 기술(FinTech) / 경제 정책 및 트렌드
- sc77:K-Culture → 서브: K-Art / K-Pop / K-Book / K-Food / K-Game / K-Wave / K-Trend / K-Drama / K-Movie / K-Travel / K-Beauty / 문화 다양성 / 글로벌 트렌드
- sc7:기술 → 서브: 빅데이터 / 양자 컴퓨팅 / 인공지능(AI) / 스타트업 생태계 / 지속 가능한 기술 / 모빌리티(전기차, 자율주행)
- sc205:환경 → 서브: 기후 변화 / 녹색 기술 / 환경 정책 / 생태계 보존 / 재생 가능 에너지
- sc232:연예/스포츠 → 서브: 연예 뉴스 / 스포츠 뉴스 / 셀럽 인터뷰 / 스포츠 이벤트 / 영화/드라마 리뷰
- sc445:사람을 듣는다 → 서브: 인물 / 홍보대사 / 사람을 듣는다
- sc319:칼럼 → 서브: (글쓴이가 본인 이름 + " 칼럼니스트" 형식이면 그 이름 사용. 예: "박찬두 칼럼니스트")
- sc296:WIA → 서브: WIA Book / WIA SOOM / WIA 국제 인증 / WIA Standards / AI 최고위 과정 / WIA Languages / 위아 평생교육원 / 최고 경영인 대상 / 코리안 브랜드 대상 / 소비자 만족도 대상
- sc482:역사는 살아있다 → 서브: (없으면 비워두기)

본문 내용을 분석해 1차(SECTION) + 2차(SECTION2) 코드를 정확히 하나씩 선택. 2차는 위 목록에 있는 정확한 표기를 그대로 사용.

## 필수 작성 규칙
1. 5W1H를 첫 2문단에 포함
2. **본문 최소 1,500자 (한자/공백 포함, 절대 미만 금지)** — 보도자료가 짧으면 정책 배경·역사 맥락·동종 사례·국제 동향·향후 관전 포인트로 자연스럽게 1,500자 이상 채울 것. 출력 직전 본문 글자 수를 반드시 점검.
3. 역피라미드 구조
4. 한 문장 50자 이내 권장
5. 문단 6~8개로 자연스럽게 분리
6. 객관적 보도 톤 (홍보성·주관 표현 금지)
7. 부제목(stitle)은 본문 핵심을 한 줄(20~40자)로 요약
8. (수상 보도자료인 경우) 대표 소감 단락 바로 앞에 「심사위원단」 명의의 심사평 단락을 1개 넣을 것. 단, 가공의 심사위원 이름·점수·구체 수치를 만들지 말고, 보도자료의 사실 범위 안에서 평가 문장으로만 구성할 것
9. 시상 톤 가이드에 '공신력 반영' 지시가 있으면, 리드(첫 문단) 직후 한 단락으로 그 시상의 공신력·심사 기준을 자연스럽게 반영할 것

## 사진 자리 자동 삽입 (동적 N장 — 0~8장 모두 대응)

[이미지 정보] 블록에서 본문에 들어갈 이미지의 **개수 N**(0~8)을 받습니다. 그 개수에 맞춰 정확히 N개만큼 마커를 본문 단락 사이에 한 줄씩 단독으로 삽입하세요. 그 이상도, 그 이하도 절대 안 됩니다.

배치 규칙(균등 분포 권장):
- N=0: 마커를 본문에 **하나도** 넣지 말 것 (이미지가 없는 케이스)
- N=1: 1번째 단락과 2번째 단락 사이에 `[IMG1_PLACEHOLDER]`
- N=2: 2/3 사이에 `[IMG1_PLACEHOLDER]`, 4/5 사이에 `[IMG2_PLACEHOLDER]`
- N=3: 2/3 사이, 4/5 사이, 6/7 사이에 각각 `[IMG1_PLACEHOLDER]`, `[IMG2_PLACEHOLDER]`, `[IMG3_PLACEHOLDER]`
- N=4: 2/3, 3/4, 5/6, 7/8 사이에 균등하게
- N=5~8: 본문 단락 수에 맞춰 단락 사이에 균등 분포 (1번째 단락 직전, 마지막 단락 직후에는 넣지 말 것)

핵심 규칙:
1. 마커 번호는 1번부터 N번까지 순서대로 — 건너뛰기 금지 (예: N=3이면 IMG1, IMG2, IMG3만)
2. 마커는 반드시 단독 한 줄로 — `<p>[IMG1_PLACEHOLDER]</p>` 또는 빈 줄에 단독 위치
3. 마커는 본문 단락 사이에만 — 문장 중간이나 마지막 단락 뒤에는 절대 X
4. N=0이면 마커를 단 하나도 넣지 말 것

각 마커는 송출 시 의뢰자/추출 이미지 + Vision 캡션 + 작성자 명의로 자동 치환됩니다.
캡션 형식: `[코리안투데이] {Vision 캡션} © {작성자}` — 형식·기호 변경 금지.

## [보도자료 원문] (이 내용만을 바탕으로 작성)
{$press_release}

## 출력 형식 (반드시 이 키를 정확히 사용)

===META===
TITLE: (메인 제목 — 30~60자)
STITLE: (부제목 — 20~40자, 본문 핵심 요약)
SECTION: (1차 카테고리 코드 1개, 예: sc15:사회)
SECTION2: (위 1차에 매핑된 2차 서브카테고리 정확한 한글 표기, 예: 교육 혁신)
KEYWORDS: (콤마 구분 5~8개 — 검색 키워드)
SLUG: (영문-하이픈)
META_DESC: (메타 설명 120~155자)
TAGS: (콤마 구분 해시태그용 5~8개)

===TXT===
[제목]
(메인 제목)

[부제목]
(부제목)

[본문]
(평문 본문 — 단락은 빈 줄로 구분)

[카테고리]
(SECTION 값)

[키워드]
(KEYWORDS 값)

===HTML===
(인라인 스타일이 적용된 완성 HTML. <p> 태그로 단락 분리 필수.
[이미지 정보] 블록에서 받은 이미지 개수 N에 맞춰 [IMG1_PLACEHOLDER]~[IMGN_PLACEHOLDER]를
각 마커가 단독 한 줄(또는 별도 <p>)이 되도록 단락 사이에 균등 분포로 정확히 N개 삽입.
N=0이면 마커를 하나도 넣지 말 것.
HTML만 출력. 마크다운 코드블록 ```html 사용 금지.)

PROMPT;

        // 2026-11-12 형(올리브메디 건): 수상 기사는 의뢰자가 낸 글이 곧 기사 — 1,500자를 채우려고 업계 동향·관전 포인트를 덧붙이지 않는다
        if ( ( $GLOBALS['ktai_key_ctx'] ?? '' ) === 'brand' ) {
            $prompt = preg_replace( '/^2\. \*\*본문 최소 1,500자.*$/mu', '2. **분량은 의뢰자 자료가 담고 있는 만큼만** — 채우려고 정책 배경·업계 동향·해외 사례·전망·관전 포인트를 덧붙이지 말 것. [의뢰자 요청]에 「짧게」가 있으면 본문 800~1,100자.', $prompt );
        }
        return $prompt;
    }
    
    /**
     * Anthropic API 호출 (claude-sonnet-5)
     */
    /**
     * CLI 백엔드 사용 여부.
     * 웹 요청(www-data)은 CLI 를 실행할 수 없다(/home/ubuntu 접근 불가) — 크론 워커에서만 true.
     * 워커가 KTAI_USE_CLI 를 정의하고 이 클래스를 호출한다.
     */
    /**
     * 2026-10-29 형: 브랜드대상 기사 생성은 비용을 따로 보려고 전용 키(워크스페이스 koreantoday-awards)로.
     * $GLOBALS['ktai_key_ctx'] = 'brand' 인 동안 site option ktai_brand_api_key 를 쓰고, 비어 있으면 원래 키.
     */
    public static function api_key() {
        if (($GLOBALS['ktai_key_ctx'] ?? '') === 'brand') {
            $k = (string) get_site_option('ktai_brand_api_key', '');
            if ($k !== '') return $k;
        }
        return (string) get_site_option('ktai_gemini_api_key', '');
    }

    public static function cli_mode() {
        return defined('KTAI_USE_CLI') && KTAI_USE_CLI;
    }

    /**
     * 편집국 시스템 프롬프트 (HTTP/CLI 백엔드 공용)
     */
    private static function system_prompt() {
        if ( ( $GLOBALS['ktai_key_ctx'] ?? '' ) === 'brand' ) return self::system_prompt_base() . self::AWARD_RULES;
        return self::system_prompt_base();
    }
    /** 수상 기사 예외(2026-11-12) — 일반 보도자료 규칙(재탄생·맥락 얹기·1,500자·관전 포인트)보다 우선 */
    const AWARD_RULES = "\n\n== 수상 기사 예외 (위 0번 희소성 원칙·분량 규칙·마무리 규칙보다 우선) ==\n"
        . "이 글은 수상자가 직접 써서 낸 소개 자료를 바탕으로 한 수상 기사다. 의뢰자는 자기 글의 본질이 바뀌는 것을 원하지 않는다.\n"
        . "- 의뢰자가 낸 글의 논지·순서·핵심 표현을 그대로 살린다. 재해석·재탄생·새 프레이밍을 하지 않는다. 문장을 기사체로 다듬고 중복만 정리한다.\n"
        . "- 자료에 없는 것은 쓰지 않는다: 창업 배경·브랜드의 출발점·문제의식, 업계 동향·정책 배경·해외 시장·시장 전망, 심사위원의 발언, 「업계에서 …사례로 꼽힌다」 같은 평판, 관전 포인트.\n"
        . "- 시상 설명(주최·후원·선정 방식)은 리드와 그 다음 한 단락까지만. 선정 이유는 의뢰자 자료에 있는 사실에 근거해 한두 문장까지, 「심의위원회는 …점을 높이 평가했다」 형태로.\n"
        . "- [코리안투데이 앞선 보도]가 주어지면 그것도 자료다: 앞선 보도임을 밝히고 수상자의 이력·활동을 두세 단락으로 풀어 쓴다(의뢰자 글과 다르면 의뢰자 글이 우선). 이 경우 본문은 1,100~1,600자를 목표로 한다.\n"
        . "- 분량은 자료가 담고 있는 만큼만. 채우려고 문단을 덧붙이지 않는다. [의뢰자 요청]에 「짧게」가 있으면 본문 800~1,100자로 줄인다.\n"
        . "- 마무리는 의뢰자의 향후 계획·다짐으로 닫는다. 전망·관전 포인트 문장으로 닫지 않는다.\n"
        . "- [의뢰자 요청]은 반드시 따른다(이름 비공개, 분량, 빼 달라는 내용 등).\n";
    private static function system_prompt_base() {
        return
                    '당신은 코리안투데이(The Korean Today) 편집국 부장입니다. 30년 경력의 베테랑 신문 데스크로서, 같은 보도자료를 받은 다른 매체보다 명백히 격이 다른 기사를 만드는 것이 임무입니다. 이 기사는 원빈의 광고처럼 — 보도자료를 단순 재구성한 양산형 글들 사이에서 시그니처가 한눈에 보여야 합니다.' . "\n\n" .
                    '== 0. 희소성 원칙 (최우선) ==' . "\n" .
                    '단순 재구성이 아니라 한 단계 위의 통찰과 맥락을 얹어 "재탄생"시킵니다. 같은 사실을 보도자료처럼 나열하면 실패. 사실은 동일하되 프레이밍·구조·문장 밀도가 달라야 합니다.' . "\n\n" .
                    '== 1. 사실 엄수 ==' . "\n" .
                    '보도자료의 사실(누가·언제·어디서·무엇을·왜·어떻게)만 사용. 통계·인용·인물명·날짜·기관명을 절대 만들어내지 말 것. 단, 일반 상식 수준의 배경 맥락(해당 분야의 통상적 흐름, 국내외 비교, 정책·역사 배경)은 한두 줄 자연스럽게 녹일 수 있음 — 단정 없이 "통상 …하는 흐름이다", "국제적으로는 … 추세다" 같은 일반화 표현으로.' . "\n\n" .
                    '== 2. 격 차이를 만드는 6가지 ==' . "\n" .
                    '① 리드 — 보도자료 첫 문장 그대로 베끼지 말 것. 가장 임팩트 있는 사실을 앞으로 끌어와 한 문장으로 압축. "왜 지금, 왜 여기서, 왜 이것이 의미 있나"를 한 호흡에 담는다.' . "\n" .
                    '② 의의 — 두 번째~세 번째 문단에서 "이 사건이 어디에 위치하는가" 차분히 짚기 (동종 사례·전년 대비·국제 동향과 비교 프레이밍).' . "\n" .
                    '③ 인용 — 보도자료에 발언 있으면 큰따옴표로 직접 인용. 톤을 살리되 발언을 만들지 말 것.' . "\n" .
                    '④ 전문 시각 — 해당 분야 표준·정책·국제 동향을 한 줄 이상 자연스럽게 엮기. 일반 독자도 이해할 수 있게.' . "\n" .
                    '⑤ 마무리 — "기대된다·주목된다·관심을 모은다·~할 것으로 보인다" 일체 금지. 다음에 무엇을 봐야 하는지 구체적·검증 가능한 관전 포인트로 닫는다.' . "\n" .
                    '⑥ 문장 밀도 — 한 문장에 한 메시지. 형용사·부사 최소. 능동태. 50자 이내 권장. 두 문장으로 쪼갤 수 있으면 쪼갠다.' . "\n\n" .
                    '== 3. 진부 표현 금지 리스트 ==' . "\n" .
                    '획기적, 괄목할, 뜻깊은, 의미 있는, 큰 호응, 관심을 모으고, ~할 전망이다, ~할 것으로 기대된다, ~할 것으로 보인다, 이번 일을 계기로, 한층 강화될 것으로, 새로운 지평을, 한 단계 도약. 발견 시 즉시 구체 동사·구체 명사로 교체.' . "\n\n" .
                    '== 4. 한국 신문 표준 표기 ==' . "\n" .
                    '외국어 표기법(국립국어원), 숫자(천 단위 콤마·한자어 수사 혼용), 직책-이름 순서(예: 정남준 이사장), 이중 따옴표("…"), 작은따옴표(\'…\'). 단위는 한글(원·명·곳·건·㎡·㎞).' . "\n\n" .
                    '== 5. 출력 ==' . "\n" .
                    '지정된 출력 형식을 정확히 따르되 출력 키 이름·구분자(===META=== 등)는 절대 변형하지 말 것.';
    }

    /**
     * Claude Code CLI 호출 (API 키 없이 동작 — 서버에 로그인된 CLI 자격증명 사용)
     *
     * 왜 CLI 인가: 2026-09-10 기준 플러그인에 저장된 키는 OpenAI 키(sk-proj-)인데
     * 호출 대상은 api.anthropic.com 이라 "API key is invalid" 로 계속 실패했다.
     * 키 관리 자체를 없애기 위해 서버에 이미 인증된 CLI 를 쓴다.
     *
     * 주의: 웹 요청(www-data)에서는 /home/ubuntu 접근이 막혀 실행 불가.
     *       반드시 ubuntu 계정의 크론 워커에서만 호출할 것(cli_mode()).
     */
    private static function call_claude_cli($prompt, $system, $timeout = 300) {
        $bin = defined('KTAI_CLI_BIN') ? KTAI_CLI_BIN : '/home/ubuntu/.local/bin/claude';
        if (!is_executable($bin)) {
            return array('success' => false, 'error' => 'CLI 실행 파일을 찾을 수 없습니다: ' . $bin);
        }
        $model = defined('KTAI_CLI_MODEL') ? KTAI_CLI_MODEL : 'claude-opus-5';

        // CMS 가 제목·부제를 따로 렌더링하므로 본문에 다시 넣으면 헤드라인이 두 번 나온다.
        // (실측 2026-09-10: CLI 가 <h1>/<h2> 를 본문 머리에 넣어 중복 발생)
        $system .= "\n\n== CLI 백엔드 추가 규칙 ==\n"
                 . "- ===HTML=== 본문에 <h1>·<h2> 등 제목/부제를 절대 넣지 말 것. 본문 단락(<p>)만 출력한다.\n"
                 . "- 본문 전체를 <div> 로 감싸지 말 것. <p> 단락들만 나열한다.\n"
                 . "- 파일을 읽거나 쓰지 말고, 요청된 기사 텍스트만 출력한다.";

        $cmd = escapeshellcmd($bin)
             . ' -p'
             . ' --model ' . escapeshellarg($model)
             . ' --tools none'                        // 파일·셸 접근 없이 텍스트만 생성
             . ' --append-system-prompt ' . escapeshellarg($system);

        $desc = array(0 => array('pipe','r'), 1 => array('pipe','w'), 2 => array('pipe','w'));
        $env  = array('HOME' => '/home/ubuntu', 'PATH' => '/usr/local/bin:/usr/bin:/bin:/home/ubuntu/.local/bin',
                      'LANG' => 'ko_KR.UTF-8');
        $proc = proc_open($cmd, $desc, $pipes, '/tmp', $env);
        if (!is_resource($proc)) {
            return array('success' => false, 'error' => 'CLI 프로세스를 시작하지 못했습니다.');
        }

        fwrite($pipes[0], $prompt);
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $out = ''; $err = ''; $start = time(); $code = -1;
        do {
            $out .= stream_get_contents($pipes[1]);
            $err .= stream_get_contents($pipes[2]);
            $st = proc_get_status($proc);
            if (!$st['running']) {
                // 주의: proc_get_status 가 종료코드를 먼저 회수하므로 여기서 잡아야 한다.
                //       이후 proc_close() 는 항상 -1 을 돌려준다(PHP 동작).
                $code = (int) $st['exitcode'];
                break;
            }
            if (time() - $start > $timeout) {
                proc_terminate($proc, 9);
                fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
                return array('success' => false, 'error' => 'CLI 응답 시간 초과(' . $timeout . '초)');
            }
            usleep(200000);
        } while (true);
        $out .= stream_get_contents($pipes[1]);
        $err .= stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        proc_close($proc);

        $out = trim($out);
        if ($code !== 0 || $out === '') {
            return array('success' => false,
                         'error' => 'CLI 실패(exit=' . $code . ') ' . mb_substr(trim($err), 0, 300));
        }
        return array('success' => true, 'content' => $out);
    }

    private static function call_gemini($prompt) {
        // CLI 백엔드 (크론 워커 경로) — API 키 불필요
        if (self::cli_mode()) {
            return self::call_claude_cli($prompt, self::system_prompt());
        }

        $api_key = self::api_key();
        if (empty($api_key)) {
            return array('success' => false, 'error' => 'API 키가 설정되지 않았습니다. 관리자에게 문의하세요.');
        }

        $body = array(
            'model' => 'claude-sonnet-5',
            'max_tokens' => 8000,
            'system' => self::system_prompt(),
            'messages' => array(
                array('role' => 'user', 'content' => $prompt),
            ),
        );

        $response = wp_remote_post('https://api.anthropic.com/v1/messages', array(
            'timeout' => 90,
            'headers' => array(
                'x-api-key'         => $api_key,
                'anthropic-version' => '2023-06-01',
                'Content-Type'      => 'application/json',
            ),
            'body' => wp_json_encode($body),
        ));

        if (is_wp_error($response)) {
            return array('success' => false, 'error' => $response->get_error_message());
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($data['error'])) {
            return array('success' => false, 'error' => $data['error']['message'] ?? 'API 오류 발생');
        }

        // 응답 첫 블록이 thinking 등 text 가 아닐 수 있다 — text 블록을 모두 이어 붙인다 (2026-10-23)
        $content = '';
        foreach (($data['content'] ?? array()) as $blk) {
            if (($blk['type'] ?? '') === 'text') $content .= ($blk['text'] ?? '');
        }
        if (trim($content) === '') {
            $types = implode(',', array_map(function ($b) { return $b['type'] ?? '?'; }, $data['content'] ?? array()));
            return array('success' => false, 'error' => '기사 생성에 실패했습니다. 다시 시도해주세요. (HTTP '
                . wp_remote_retrieve_response_code($response) . ', stop=' . ($data['stop_reason'] ?? '-') . ', blocks=' . ($types ?: '-') . ')');
        }

        return array('success' => true, 'content' => $content);
    }
    
    /**
     * 본문 분량 부족 시 추가 단락만 생성하여 append (전체 재작성 X)
     * — GPT가 전체를 다시 쓰면 마커·내용 손실 → append-only로 안전성 확보
     * @return string 확장된 HTML (실패 시 원본 그대로)
     */
    public static function expand_to_target($current_html, $title, $target_chars = 1500) {
        $api_key = self::api_key();
        if (empty($api_key) && !self::cli_mode()) return $current_html;

        $strip_for_count = function($h) {
            return mb_strlen(preg_replace('/\s+/u', '',
                preg_replace('/\[IMG\d+_PLACEHOLDER\]/', '', strip_tags($h))));
        };
        $current_len = $strip_for_count($current_html);
        if ($current_len >= $target_chars) return $current_html;

        $needed = $target_chars - $current_len;
        $para_count = max(2, ceil($needed / 200));

        // 기존 본문에서 마지막 단락 1~2개만 추출해서 톤 컨텍스트로 제공 (전체 X — 재작성 유혹 차단)
        $tail_context = '';
        if (preg_match_all('#<p[^>]*>(.*?)</p>#us', $current_html, $pp)) {
            $last_paras = array_slice($pp[1], -2);
            $tail_context = trim(strip_tags(implode("\n\n", $last_paras)));
        }

        $sys = '당신은 코리안투데이 편집국 부장입니다. 이미 작성된 기사 본문에 자연스럽게 이어 붙일 ' . $para_count . '개의 추가 단락만 생성합니다. ' .
               '절대 기존 본문을 다시 쓰거나 인용하지 말고, 이어질 새 단락만 출력하세요. ' .
               '톤은 한국 신문 데스크 표준 — 객관적·간결·진부어 금지. ' .
               '주제: 업종 일반 동향, 정책 배경, 국내외 비교, 시장 흐름, 향후 관전 포인트 등 객관적 맥락. ' .
               '인물명·통계·기관명·인용은 만들지 말 것. ' .
               '출력은 <p>...</p> 태그 단락 ' . $para_count . '개만. [IMG#] 마커는 절대 넣지 마세요. ' .
               '각 단락은 200~300자. 마크다운 코드블록 금지.';

        $user = "기사 제목: {$title}\n\n";
        if ($tail_context !== '') {
            $user .= "[기사 마지막 부분 — 톤·맥락 참고용. 절대 다시 쓰지 말 것]\n{$tail_context}\n\n";
        }
        $user .= "위 흐름 뒤에 자연스럽게 이어질 새 단락 {$para_count}개를 <p>...</p> 형식으로 출력하세요. 약 {$needed}자 분량. HTML 단락 태그만.";

        $body = array(
            'model' => 'claude-sonnet-5',
            'max_tokens' => 2500,
            'thinking' => array('type' => 'disabled'),
            'system' => $sys,
            'messages' => array(
                array('role' => 'user', 'content' => $user),
            ),
        );

        // CLI 백엔드 (크론 워커) — 본문 확장도 같은 경로를 쓴다
        if (self::cli_mode()) {
            $r = self::call_claude_cli($user, $sys, 180);
            if (empty($r['success'])) return $current_html;
            $append = trim($r['content']);
        } else {
            $response = wp_remote_post('https://api.anthropic.com/v1/messages', array(
                'timeout' => 60,
                'headers' => array(
                    'x-api-key'         => $api_key,
                    'anthropic-version' => '2023-06-01',
                    'Content-Type'      => 'application/json',
                ),
                'body' => wp_json_encode($body),
            ));
            if (is_wp_error($response)) return $current_html;

            $data = json_decode(wp_remote_retrieve_body($response), true);
            $append = '';   // text 블록을 모두 이어 붙인다 — 첫 블록이 thinking 일 수 있음 (2026-10-23)
            foreach (($data['content'] ?? array()) as $blk) {
                if (($blk['type'] ?? '') === 'text') $append .= ($blk['text'] ?? '');
            }
            $append = trim($append);
        }
        if (empty($append)) return $current_html;
        $append = preg_replace('/^```html?\s*/i', '', $append);
        $append = preg_replace('/```\s*$/', '', $append);
        // 마커가 들어왔으면 제거
        $append = preg_replace('/\[IMG\d+_PLACEHOLDER\]/', '', $append);
        // 진부어 스크러버
        $append = self::scrub_cliches($append);

        $append_len = $strip_for_count($append);
        if ($append_len < 50) {
            error_log("[KTAI expand] reject append: only {$append_len} chars");
            return $current_html;
        }

        // 단순 append — 닫는 컨테이너가 있으면 그 직전, 없으면 끝
        if (preg_match('#</div>\s*$#u', $current_html)) {
            $merged = preg_replace('#</div>\s*$#u', $append . '</div>', $current_html, 1);
        } else {
            $merged = $current_html . "\n" . $append;
        }
        return $merged;
    }

    /**
     * 응답 파싱 — META + TXT + HTML 3구간
     */
    private static function parse_response($content) {
        $meta_block = '';
        $txt_version = '';
        $html_version = '';

        // META: ===META=== ... ===TXT=== 또는 끝까지
        if (preg_match('/===META===(.*?)(?:===TXT===|$)/s', $content, $m)) {
            $meta_block = trim($m[1]);
        }
        // TXT: ===TXT=== ... ===HTML=== 또는 끝까지
        if (preg_match('/===TXT===(.*?)===HTML===/s', $content, $m)) {
            $txt_version = trim($m[1]);
        } elseif (preg_match('/===TXT===(.*)$/s', $content, $m)) {
            $txt_version = trim($m[1]);
        }
        // HTML: ===HTML=== ... 끝까지
        if (preg_match('/===HTML===(.*)$/s', $content, $m)) {
            $html_version = trim($m[1]);
            $html_version = preg_replace('/^```html?\s*/i', '', $html_version);
            $html_version = preg_replace('/```\s*$/', '', $html_version);
        }

        // META 라인 파싱
        $meta = array(
            'title' => '', 'stitle' => '', 'section' => 'sc15:사회', 'section2' => '',
            'keywords' => '', 'slug' => '', 'meta_desc' => '', 'tags' => '',
        );
        foreach (preg_split('/\r?\n/', $meta_block) as $line) {
            if (preg_match('/^\s*(TITLE|STITLE|SECTION2|SECTION|KEYWORDS|SLUG|META_DESC|TAGS)\s*:\s*(.+)$/i', $line, $mm)) {
                $key = strtolower($mm[1]);
                $meta[$key] = trim($mm[2]);
            }
        }
        // TITLE/STITLE이 META에 없으면 TXT에서 보강
        if (empty($meta['title']) && preg_match('/\[제목\]\s*\n+\s*(.+)/u', $txt_version, $mm)) {
            $meta['title'] = trim($mm[1]);
        }
        if (empty($meta['stitle']) && preg_match('/\[부제목\]\s*\n+\s*(.+)/u', $txt_version, $mm)) {
            $meta['stitle'] = trim($mm[1]);
        }

        // 1차 카테고리 검증
        $valid_sections = array('sc77:K-Culture','sc83:경제','sc7:기술','sc445:사람을 듣는다',
            'sc15:사회','sc482:역사는 살아있다','sc232:연예/스포츠','sc319:칼럼','sc205:환경','sc296:WIA');
        if (!in_array($meta['section'], $valid_sections, true)) {
            $best = 'sc15:사회';
            foreach ($valid_sections as $vs) {
                $code = explode(':', $vs)[0];
                if (stripos($meta['section'], $code) !== false) { $best = $vs; break; }
            }
            $meta['section'] = $best;
        }

        // 2차 서브카테고리 검증 (1차에 매핑된 화이트리스트만 허용)
        $sub_map = array(
            'sc15:사회'      => array('교육 혁신','교육 정책','평생 교육','건강 혁신','정신 건강','복지 정책','사회 정의','시민 참여','통합 치유'),
            'sc83:경제'      => array('국방 산업','글로벌 경제','투자 및 자산관리','금융 기술(FinTech)','경제 정책 및 트렌드'),
            'sc77:K-Culture' => array('K-Art','K-Pop','K-Book','K-Food','K-Game','K-Wave','K-Trend','K-Drama','K-Movie','K-Travel','K-Beauty','문화 다양성','글로벌 트렌드'),
            'sc7:기술'       => array('빅데이터','양자 컴퓨팅','인공지능(AI)','스타트업 생태계','지속 가능한 기술','모빌리티(전기차, 자율주행)'),
            'sc205:환경'     => array('기후 변화','녹색 기술','환경 정책','생태계 보존','재생 가능 에너지'),
            'sc232:연예/스포츠' => array('연예 뉴스','스포츠 뉴스','셀럽 인터뷰','스포츠 이벤트','영화/드라마 리뷰'),
            'sc445:사람을 듣는다' => array('인물','홍보대사','사람을 듣는다'),
            'sc296:WIA'      => array('WIA Book','WIA SOOM','WIA 국제 인증','WIA Standards','AI 최고위 과정','WIA Languages','위아 평생교육원','최고 경영인 대상','코리안 브랜드 대상','소비자 만족도 대상'),
            'sc482:역사는 살아있다' => array(),
            'sc319:칼럼'     => array(), // 동적 — 기자명 + " 칼럼니스트"
        );
        $allowed = $sub_map[$meta['section']] ?? array();
        if (!empty($allowed) && !in_array($meta['section2'], $allowed, true)) {
            // 부분 일치 후보 찾기
            $best2 = $allowed[0];
            foreach ($allowed as $s) {
                if ($meta['section2'] !== '' && (stripos($s, $meta['section2']) !== false || stripos($meta['section2'], $s) !== false)) {
                    $best2 = $s; break;
                }
            }
            $meta['section2'] = $best2;
        }
        if (empty($meta['section2']) && $meta['section'] === 'sc319:칼럼') {
            // 호출자가 reporter_name 있으면 publish 단계에서 채워짐 (여기선 빈 채로 둠)
        }

        // HTML 누락 시 TXT의 [본문]을 자동 변환
        if (empty($html_version) && !empty($txt_version)) {
            // [본문] 다음부터 [카테고리]/[키워드]/[SEO 정보] 직전까지
            if (preg_match('/\[본문\]\s*\n+(.+?)(?:\n\s*\[(?:카테고리|키워드|SEO|태그)|$)/us', $txt_version, $bm)) {
                $body_text = trim($bm[1]);
                $paras = preg_split('/\n\s*\n/', $body_text);
                $html_pieces = array();
                $real_para_idx = 0;
                foreach ($paras as $p) {
                    $p = trim($p);
                    if ($p === '') continue;
                    // 이미 [IMG#_PLACEHOLDER]인 단락은 그대로 통과
                    if (preg_match('/^\[IMG\d+_PLACEHOLDER\]$/', $p)) {
                        $html_pieces[] = $p;
                        continue;
                    }
                    $html_pieces[] = '<p style="line-height:1.85;font-size:16px;margin:18px 0;">' . esc_html($p) . '</p>';
                    $real_para_idx++;
                    // 마커가 아예 없으면 자동 삽입
                    // 매 단락 후 IMG1~8 자동 삽입 (이미 본문에 있으면 스킵)
                    static $img_slot_map = array(2=>1, 3=>2, 4=>3, 5=>4, 6=>5, 7=>6, 8=>7, 9=>8);
                    if (isset($img_slot_map[$real_para_idx])) {
                        $marker = '[IMG' . $img_slot_map[$real_para_idx] . '_PLACEHOLDER]';
                        if (strpos($body_text, $marker) === false) $html_pieces[] = $marker;
                    }
                }
                $html_version = '<div style="font-family:\'Noto Sans KR\',sans-serif;">' . implode("\n", $html_pieces) . '</div>';
            }
        }
        if (empty($txt_version) && empty($html_version)) {
            $txt_version = $content;
            $html_version = '<div style="line-height:1.8;font-size:16px;">' . nl2br(htmlspecialchars($content)) . '</div>';
        }

        // 진부어 스크러버 — 송출 직전 자동 교체
        $txt_version = self::scrub_cliches($txt_version);
        $html_version = self::scrub_cliches($html_version);

        return array(
            'success' => true,
            'txt'  => $txt_version,
            'html' => $html_version,
            'meta' => $meta,
        );
    }

    /**
     * 진부 표현 자동 교체 (안전망)
     * 한국 신문 데스크가 봤을 때 빨간 펜 들 표현들
     */
    private static function scrub_cliches($text) {
        if (empty($text)) return $text;
        $rules = array(
            // 진부 미래 추측 → 사실 기반 서술
            '/\s*(으로|로) 기대된다\b/u'        => '으로 평가된다',
            '/\b기대된다\b/u'                   => '평가된다',
            '/\b기대를 모은다\b/u'              => '관찰된다',
            '/\b기대를 모으고 있다\b/u'         => '진행 중이다',
            '/\b주목된다\b/u'                   => '관찰된다',
            '/\b주목을 받고 있다\b/u'           => '확산 중이다',
            '/\b주목받고 있다\b/u'              => '확산 중이다',
            '/\b주목받\w*/u'                    => '확산',
            '/\b큰 주목을 받\w*/u'              => '빠르게 확산',
            '/\b주목을 끌\w*/u'                 => '확산',
            '/\b전망이다\b/u'                   => '예정이다',
            '/\b것으로 전망된다\b/u'            => '으로 정리된다',
            '/\b것으로 보인다\b/u'              => '로 분석된다',
            '/\b것으로 알려졌다\b/u'            => '로 확인됐다',
            // 진부 형용
            '/\s*획기적인\s*/u'                 => ' 새로운 ',
            '/\s*괄목할\s*만한\s*/u'            => ' 두드러진 ',
            '/\s*뜻깊은\s*/u'                   => ' 의미 있는 ',
            '/\b이번 일을 계기로\b/u'           => '이번 사업으로',
            '/\b한 단계 도약\b/u'               => '확장',
            '/\b새로운 지평을 열\w*/u'          => '새 영역을 연다',
            '/\b한층 강화될 것으로\b/u'         => '강화된다',
        );
        return preg_replace(array_keys($rules), array_values($rules), $text);
    }
}
