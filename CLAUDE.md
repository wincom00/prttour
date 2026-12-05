# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## 개요 — 푸른투어 ERP (prttour_myprt)

푸른투어 인트라넷 ERP. 절차형 PHP + jQuery + Bootstrap 레거시 앱이고, **저장소 루트가 곧 웹 루트**다 (루트에 PHP 페이지 약 270개).
상위 [d:\www\CLAUDE.md](../CLAUDE.md)의 공통 규칙이 깔려 있고, 응답·작업 원칙은 [AGENTS.md](AGENTS.md)(gitignore 대상, 로컬 전용)에 있다. 이 문서는 이 저장소에만 해당하는 사실을 적는다.

- 운영 도메인: `myprt.biz` (`$WEB_BASE_PATH`). 업로드 이미지는 `myprt.org`에서 서빙 (`UPLOAD_URL`, `PRODUCT_IMG_URL` 상수, `include/inc_base.php`)
- 로컬: Laragon (`http://localhost`)

---

## 명령어

빌드·린트·패키지 설치 없음. 검증은 문법 검사 + CLI 체크 스크립트 + 브라우저 확인.

```bash
# 문법 검사 — 운영 8.2, 로컬 7.4 양쪽 다 통과해야 한다
C:/laragon/bin/php/php-8.2.28-nts-Win32-vs16-x64/php.exe -l 파일.php
C:/laragon/bin/php/php-7.4.33-nts-Win32-vc15-x64/php.exe -l 파일.php

# CLI 검증 스크립트 (tests/) — 로컬 127.0.0.1/prtadmindb 에 붙고 트랜잭션 ROLLBACK 으로 흔적을 남기지 않음
php tests/hotel_rate_check.php
php tests/guide_save1_check.php

# 출발안내 메일 cron — 먼저 --dry-run 으로 확인
php tools/cron_depart_notice.php --dry-run
```

`tests/*.php`는 프레임워크 없는 단일 스크립트다. 새 검증도 같은 방식(CLI 전용 가드 `PHP_SAPI !== 'cli'`, `DATA_CHANGE_LOG_DIR`을 임시 폴더로 돌림, ROLLBACK)으로 만든다.

---

## 요청 처리 흐름

```text
page.php
 └ include/header.php                  # google_block.php → inc_base.php, 이후 HTML <head> + CDN 에셋 + 상단 메뉴(printMenu)
    └ include/inc_base.php
       ├ php74_82_compat.php           # PHP 7.4/8.2 호환 shim
       ├ extract($_GET/$_POST/$_SERVER/$_COOKIE/$_FILES)
       ├ dbconn.php                    # mysql_compat.php → mysql_connect, TZ·utf8mb4 설정
       ├ c_misc_inc.php / func_list.php / purun_func.php
       ├ PHPMailer/class.phpmailer.php, ses.php
       └ 쿠키 MEMLOGIN_ADMIN_PURUN 있으면 → $user_info(getinfo_Member), $user_dbinfo(getinfo_dbMember)
 └ include/side_m.php                  # 페이지 하단에서 include
```

- 대부분 페이지가 `include "include/header.php";`로 시작한다 (`header_n.php`는 2곳만). 인증은 페이지마다 직접: 쿠키가 비었으면 `login.php`로 보낸다. **`check_auth()` 같은 공통 함수는 없고, `$_SESSION`도 쓰지 않는다.**
- 메뉴 권한: `hasMenuAccess($division, $par_idx, $sub_idx)` / `hasMenuAccess2($filename)` (`include/func_list.php`) → `menu_info_user` 테이블.
- 메뉴 자체는 DB(`menu_info`)에서 `printMenu()`가 그린다. **메뉴 추가는 코드가 아니라 `menu_info` + `menu_info_user` INSERT.**
- 비밀번호 26일 만료 검사는 `login.php`에 있다.

### DB 계층

- `include/dbconn.php`는 **gitignore 대상**(템플릿은 `dbconn.sample.php`). Windows에서는 로컬 `127.0.0.1`, 그 외(운영 리눅스)는 운영 DB에 붙는다. `dbq()`, `esc()` 헬퍼가 여기 있다.
- `include/mysql_compat.php`가 `mysql_*`를 mysqli로 구현한다. 그 안의 `mysql_query()`가 **INSERT/UPDATE/DELETE/ALTER 등 모든 쓰기 쿼리를 `logs/data_change/*.jsonl`에 자동 기록**한다 (`include/data_change_logger.php`, 6개월 보존, 조회 화면 `data_change_log.php`). 따라서 쓰기는 반드시 `mysql_query()`를 거쳐야 이력이 남는다.

### 공통 함수 위치

- `include/func_list.php` — 권한·메뉴·예약/견적/호텔 조회 헬퍼, `credit_process()`(결제)
- `include/purun_func.php` — `getinfo_dbMember()`, 메일 함수 `mailsend_a / k / h / g`. 메일은 새로 만들지 말고 이걸 쓴다.
- `include/coop_rpt_inc.php` — 업체정산 리포트(`cooperation_rpt_*.php`) 공통

---

## 프론트엔드: Bootstrap 5 전환 중

`include/bootstrap_assets.php`가 Bootstrap 버전을 고른다 (`header.php`, `header_n.php`에서 `prt_bs_css()` / `prt_bs_js()` 호출).

- 기본값 `PRT_BS_DEFAULT = 5` → Bootstrap 5.3.8(`/bootstrap5/`) + 호환 레이어 `css/bs3-compat.css`, `js/bs3-compat.js`. 기존 BS3 마크업(`data-toggle`, `.in`, `hidden` 등)은 이 레이어 덕에 그대로 동작한다.
- 같은 페이지를 BS3로 비교: URL에 `?bs=3`. 전체 롤백: `PRT_BS_DEFAULT`를 3으로.
- **새 코드는 BS5 클래스·`data-bs-*`를 직접 쓰고 호환 레이어에 기대지 않는다.**
- `bootstrap5/css/bootstrap.min.css`는 표 셀 규칙 1개가 패치된 파일이다(첫 줄 주석). 업그레이드 시 다시 적용.
- 루트 font-size가 BS3(10px)와 다르므로 `rem` 단위 CSS는 px로 바꿔야 같은 크기가 나온다 (`css/purun.css` 참고).

전역 JS 객체 `pt`는 `js/purun.js`에 있다 (datepicker는 `$.extend({}, pt.defaults.datepicker, {...})`로 상속).

---

## 이 저장소 고유의 주의점

- **줄바꿈은 LF**다 (루트·`include/` PHP 전부 LF 확인). 상위 공통 문서의 "레거시 PHP는 CRLF" 규칙은 이 저장소에 해당하지 않는다.
- 백업 파일이 많다. 편집 금지: `*_050922.php`처럼 날짜 접미사, `*_mt.php`, `*_1222.php`, `*.php_200212`, `*.mailbox_backup_*`, `login_old.php`, `bakups/`, `_bak_*/`. 예) 실제 예약 화면은 `base_reservation_m.php`(약 250KB — 해당 섹션만 수정).
- 써드파티(`PHPMailer/`, `lib/`, `vendor/`, `file-manager/`, `messenger/`)는 수정하지 않는다. 예외는 PHP 8에서 실제로 깨지는 부분의 최소 수정뿐 (예: `file-manager/core/autoload.php`의 `__autoload` → `spl_autoload_register`).
- `uploadfile-receive.php`는 의도적으로 인증 없는 공개 업로더다. 인증을 추가하지 않는다.
- hellousa_intra에서 기능을 이식할 때는 메뉴 sub 번호, 코드값 등 이 저장소 고유값을 덮어쓰지 않는다.
- 스키마 변경 SQL은 `tools/*.sql` / `tools/apply_*.php`에 두고, 운영 적용은 사용자가 직접 한다.
