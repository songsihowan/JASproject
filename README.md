# 네이버 로그인 시스템 — 설치 가이드

닷홈(일반 웹호스팅) + PHP + MySQL 환경용 소셜 로그인입니다.
이 폴더의 파일을 닷홈에 올리고 아래 순서대로 설정하면 "네이버로 로그인"이 동작합니다.

## 파일 구성과 역할

| 파일 | 역할 | 왜 필요한가 |
|---|---|---|
| `config.php` | 설정 모음(DB·네이버 키) | 민감한 값을 한곳에서 관리하기 위해 |
| `db.php` | DB 연결 함수 | 연결 코드를 반복하지 않기 위해 |
| `schema.sql` | users 테이블 정의 | 데이터를 담을 그릇을 만들기 위해 |
| `index.php` | 로그인 첫 화면 | 시작 입구(네이버 버튼)가 필요해서 |
| `naver_auth.php` | 네이버로 보내기 | 본인 확인을 네이버에 맡기기 위해 |
| `naver_callback.php` | 돌아와서 처리(핵심) | 토큰 교환·정보 수령·회원 저장·로그인 |
| `dashboard.php` | 로그인 후 화면 | 성공을 확인하고 기능을 붙일 자리 |
| `logout.php` | 로그아웃 | 로그인 상태를 안전히 끝내기 위해 |

## 설치 순서

### 1단계 — 네이버 애플리케이션 등록
1. https://developers.naver.com 접속 → 로그인 → **Application → 애플리케이션 등록**
2. 사용 API에서 **네이버 로그인** 선택, 제공 정보로 **이름·이메일·프로필사진** 체크
3. 환경 추가에서 **PC 웹**, 서비스 URL에 내 도메인(예: `https://example.dothome.co.kr`)
4. **Callback URL**에 정확히 입력: `https://내도메인/sns-login/naver_callback.php`
   - ⚠️ 이 주소가 `config.php`의 `NAVER_CALLBACK_URL`과 **글자 하나까지 같아야** 합니다. 다르면 로그인이 거부됩니다.
5. 발급된 **Client ID / Client Secret**을 복사

### 2단계 — DB 테이블 만들기
1. 마이닷홈 → 호스팅 관리 → DB 관리(myadmin/phpMyAdmin) 접속
2. **SQL** 탭에 `schema.sql` 내용을 붙여넣고 실행 → `users` 테이블 생성 확인

### 3단계 — config.php 값 채우기
`config.php`를 열어 아래를 본인 값으로 교체:
- `DB_NAME`, `DB_USER`, `DB_PASS` — 마이닷홈 호스팅 상세보기의 DB 정보
- `NAVER_CLIENT_ID`, `NAVER_CLIENT_SECRET` — 1단계에서 발급받은 값
- `NAVER_CALLBACK_URL`, `BASE_URL` — 내 도메인 기준 주소

### 4단계 — 파일 업로드
1. FTP(파일질라 등)로 닷홈 접속 → `html` 폴더 아래에 `sns-login` 폴더째 업로드
2. 브라우저에서 `https://내도메인/sns-login/` 접속
3. **네이버로 시작하기** 클릭 → 동의 → 대시보드에 "로그인 성공"이 뜨면 완료 ✅

## 보안에서 신경 쓴 점 (왜 이렇게 했나)

- **state 검증**: 가짜 로그인 응답을 막기 위해(CSRF 방지)
- **준비된 쿼리(PDO prepared statement)**: SQL 인젝션을 막기 위해
- **session_regenerate_id**: 로그인 직후 세션 ID 교체로 세션 고정 공격 방지
- **htmlspecialchars 출력**: 이름 등 출력 시 XSS 방지
- **비밀번호를 저장하지 않음**: 본인 확인을 네이버에 맡겨, 우리가 비밀번호를 다루지 않음

## 다음 단계
로그인이 되면 `dashboard.php` 자리에 예약 글쓰기 → 발행 현황 → 템플릿을 차례로 붙이면 됩니다(기획서 로드맵 1~3주차). 카카오·구글 로그인은 `naver_auth.php`/`naver_callback.php`를 복사해 주소만 바꾸면 쉽게 추가됩니다.
