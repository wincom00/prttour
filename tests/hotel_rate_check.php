<?php
// 호텔 기간별 요금 계산 검증 — CLI 전용. 실행: php tests/hotel_rate_check.php
// ※ include/dbconn.php 는 운영 DB를 가리키므로 쓰지 않고 로컬 127.0.0.1 / prtadmindb 에 직접 붙는다.
// hotel_rate 는 임시테이블(세션 종료시 소멸), 가짜 배정(ZZTEST*)·정산은 트랜잭션 안에서 넣고 ROLLBACK → DB에 흔적 없음.
// 검증 대상: hotel_cal2 자동채움 / 정산목록 일괄 자동정산 / 호텔배정 연동이 모두 쓰는 getHotelRate · buildHotelAutoSettle · saveHotelAutoSettle.
if (PHP_SAPI !== 'cli') { header('HTTP/1.1 404 Not Found'); exit; }
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
define('DATA_CHANGE_LOG_DIR', sys_get_temp_dir().'/hotel_rate_check_log');   // 변경이력 로그도 운영 로그폴더에 남기지 않음
$inc = __DIR__.'/../include/';
require_once $inc.'php74_82_compat.php';
require_once $inc.'mysql_compat.php';
$dbConn = mysql_connect('127.0.0.1', 'root', '') or exit("로컬 MySQL 접속 실패\n");
mysql_select_db(getenv('HOTEL_CHECK_DB') ?: 'prtadmindb', $dbConn);
mysql_query("SET NAMES utf8mb4", $dbConn);
include_once $inc.'c_misc_inc.php';
include_once $inc.'func_list.php';
include_once $inc.'purun_func.php';

mysql_query("CREATE TEMPORARY TABLE hotel_rate (
    seq_no int NOT NULL AUTO_INCREMENT PRIMARY KEY, h_code varchar(50) NOT NULL, item_code varchar(10) NOT NULL DEFAULT 'ROOM',
    season_name varchar(50), start_date date NOT NULL, end_date date NOT NULL, rate decimal(12,2) NOT NULL,
    memo varchar(200), userid varchar(20), wdate datetime)", $dbConn);
if (!hotelRateReady()) exit("hotel_rate 를 인식하지 못함 (HOTEL_RATE_AUTO=false?)\n");

mysql_query("START TRANSACTION", $dbConn);
$fail = 0;
function ck($label, $got, $want) {
    global $fail;
    $ok = ((string)$got === (string)$want);
    if (!$ok) $fail++;
    printf("  %-4s %-58s 기대 %-10s 결과 %s\n", $ok ? 'OK' : 'FAIL', $label, var_export($want, true), var_export($got, true));
}
function q1($sql) { global $dbConn; return mysql_fetch_assoc(mysql_query($sql, $dbConn)); }
function rate($h, $item, $s, $e, $r, $season) {
    global $dbConn;
    mysql_query("INSERT INTO hotel_rate (h_code, item_code, season_name, start_date, end_date, rate, memo, userid, wdate)
                 VALUES ('$h', '$item', '$season', '$s', '$e', $r, 'check', 'cli', now())", $dbConn);
}
function assign($g, $h, $stDate, $day, $pcnt) {
    global $dbConn;
    mysql_query("INSERT INTO hotel_assign (grand_eCode, sub_eCode, hotel_code, stDate, day, pcnt, wdate)
                 VALUES ('$g', 'ZZTEST-S', '$h', '$stDate', $day, $pcnt, now())", $dbConn);
}
function dayRates($b) {
    $o = array();
    foreach ($b['days'] as $d) $o[] = $d['stay_date'].'='.($d['rate'] === '' ? '없음' : $d['rate']);
    return implode(' ', $o);
}

// ── 요금표 ──
rate('ZZT001', 'ROOM', '2026-01-01', '2026-12-31', 100, '연중2026');
rate('ZZT001', 'ROOM', '2026-07-01', '2026-08-31', 150, '성수기');
rate('ZZT001', 'ROOM', '2026-08-15', '2026-08-15', 200, '특정일');
rate('ZZT001', 'ROOM', '2027-01-01', '2027-12-31', 110, '연중2027');
rate('ZZT001', 'ROOM', '2026-10-01', '2026-10-10', 120, '행사A(먼저 등록)');
rate('ZZT001', 'ROOM', '2026-10-01', '2026-10-10', 125, '행사B(나중 등록)');
rate('ZZT001', '1500', '2026-01-01', '2026-12-31', 20, '조식 연중');
rate('ZZT001', '1500', '2026-07-01', '2026-08-31', 25, '조식 성수기');
rate('ZZT002', 'ROOM', '2026-06-01', '2026-06-30', 90, '6월만');

echo "1) 날짜별 요금 조회 (getHotelRate)\n";
$cases = array(
    array('2026-06-30', 100, '성수기 시작 전날 → 연중'),
    array('2026-07-01', 150, '성수기 시작일 당일 포함'),
    array('2026-08-15', 200, '특정일이 성수기보다 우선'),
    array('2026-08-31', 150, '성수기 종료일 당일 포함'),
    array('2026-09-01', 100, '성수기 끝난 다음날 → 연중'),
    array('2026-10-05', 125, '같은 길이 기간 겹침 → 나중 등록 우선'),
    array('2027-01-01', 110, '해 바뀜 → 2027 요금'),
);
foreach ($cases as $c) {
    $r = getHotelRate('ZZT001', 'ROOM', $c[0]);
    ck("ZZT001 {$c[0]} {$c[2]}", $r ? (float)$r['rate'] : null, (float)$c[1]);
}
ck('ZZT001 2028-01-01 등록 기간 밖 → 없음', getHotelRate('ZZT001', 'ROOM', '2028-01-01'), null);
$r = getHotelRate('ZZT001', '1500', '2026-09-01');
ck('ZZT001 조식 2026-09-01 → 조식 연중', $r ? (float)$r['rate'] : null, 20.0);

echo "\n2) 여러 박 행사 — 숙박일마다 다른 기간 요금 (buildHotelAutoSettle)\n";
// 8/30 출발 3박, 2실: 8/30·8/31 성수기 150, 9/1 연중 100 / 조식은 같은 날짜 기준 25·25·20
assign('ZZTEST-E1', 'ZZT001', '2026-08-30', 1, 2);
assign('ZZTEST-E1', 'ZZT001', '2026-08-30', 2, 2);
assign('ZZTEST-E1', 'ZZT001', '2026-08-30', 3, 2);
$specs = array(array('h_code' => '', 'etc_code' => '1500', 'rate' => '', 'cnt' => ''));
$b = buildHotelAutoSettle('ZZTEST-E1', 'ZZTEST-S', $specs);
ck('E1 숙박일별 요금', dayRates($b), '2026-08-30=150 2026-08-31=150 2026-09-01=100');
ck('E1 객실금액 (150×2+150×2+100×2)', $b['room_amt'], 800);
ck('E1 조식금액 (25×4+20×2)', $b['etc_amt'], 140);
ck('E1 합계', $b['total'], 940);

// 12/30 출발 3박: 연말 100·100, 1/1 은 2027 요금 110
assign('ZZTEST-E2', 'ZZT001', '2026-12-30', 1, 1);
assign('ZZTEST-E2', 'ZZT001', '2026-12-30', 2, 1);
assign('ZZTEST-E2', 'ZZT001', '2026-12-30', 3, 1);
$b = buildHotelAutoSettle('ZZTEST-E2', 'ZZTEST-S');
ck('E2 해 바뀜 숙박일별 요금', dayRates($b), '2026-12-30=100 2026-12-31=100 2027-01-01=110');
ck('E2 객실금액', $b['room_amt'], 310);

// 푸른 전용: 방갯수 0.5 단위 (1.5실 × 150 = 225, 정수로 자르면 150이 됨)
assign('ZZTEST-E3', 'ZZT001', '2026-07-10', 1, 1.5);
$b = buildHotelAutoSettle('ZZTEST-E3', 'ZZTEST-S');
ck('E3 방갯수 1.5 × 150', $b['room_amt'], 225);
ck('E3 객실수 합계', $b['rooms'], 1.5);

// 일차 0(추가일차) → 출발일
assign('ZZTEST-E6', 'ZZT001', '2026-08-15', 0, 1);
$b = buildHotelAutoSettle('ZZTEST-E6', 'ZZTEST-S');
ck('E6 일차 없음 → 출발일(8/15) 요금', dayRates($b), '2026-08-15=200');

// 요금 기간이 끊긴 날 → 요금 미등록으로 잡혀야 함 (일괄 자동정산은 건너뜀)
assign('ZZTEST-E5', 'ZZT002', '2026-06-30', 1, 1);
assign('ZZTEST-E5', 'ZZT002', '2026-06-30', 2, 1);
$b = buildHotelAutoSettle('ZZTEST-E5', 'ZZTEST-S');
ck('E5 6/30 있음, 7/1 기간 밖', dayRates($b), '2026-06-30=90 2026-07-01=없음');
ck('E5 요금 미등록 목록', implode(',', $b['missing']), 'ZZT002 2026-07-01');

echo "\n3) 저장 (saveHotelAutoSettle → hotel_settle / hotel_settleetc / hotel_settlesum)\n";
$b = buildHotelAutoSettle('ZZTEST-E1', 'ZZTEST-S', $specs);
$total = saveHotelAutoSettle('ZZTEST-E1', 'ZZTEST-S', $b, 'check', true);
$s1 = q1("SELECT GROUP_CONCAT(CONCAT(rate_rm,'x',room_cnt,'=',hotel_amt) ORDER BY seq_no) v FROM hotel_settle WHERE grand_eCode='ZZTEST-E1'");
$s2 = q1("SELECT GROUP_CONCAT(CONCAT(rate,'x',cnt,'=',etc_amt) ORDER BY seq_no) v FROM hotel_settleetc WHERE grand_eCode='ZZTEST-E1'");
$s3 = q1("SELECT real_amt, status FROM hotel_settlesum WHERE grand_eCode='ZZTEST-E1'");
ck('E1 저장된 객실행', $s1['v'], '150x2=300.00,150x2=300.00,100x2=200.00');
ck('E1 저장된 조식행', $s2['v'], '25x4=100.00,20x2=40.00');
ck('E1 저장된 합계 / 상태', $s3['real_amt'].' '.$s3['status'], '940.00 AUTO');
ck('E1 반환 합계', $total, 940);
ck('E1 상태 문구', getHotelStStatus('ZZTEST-E1', 'ZZTEST-S', ''), '정산대기');

echo "\n4) 호텔배정 연동 (syncHotelSettleFromAssign)\n";
mysql_query("UPDATE hotel_assign SET pcnt=3 WHERE grand_eCode='ZZTEST-E1' AND `day`=1", $dbConn);
$msg = syncHotelSettleFromAssign('ZZTEST-E1', 'ZZTEST-S');
$s3 = q1("SELECT real_amt, status FROM hotel_settlesum WHERE grand_eCode='ZZTEST-E1'");
ck('E1 1일차 3실로 변경 → 객실 950 + 조식 140 유지', $s3['real_amt'].' '.$s3['status'], '1090.00 AUTO');
ck('E1 안내문', $msg, '호텔정산: 자동정산 반영 (합계 1,090.00)');
mysql_query("UPDATE hotel_settlesum SET status='DONE' WHERE grand_eCode='ZZTEST-E1'", $dbConn);
ck('E1 담당자 확정분은 손대지 않음', syncHotelSettleFromAssign('ZZTEST-E1', 'ZZTEST-S'), '호텔정산: 담당자가 저장한 정산이라 자동 반영하지 않았습니다.');
ck('E1 확정 상태 문구', getHotelStStatus('ZZTEST-E1', 'ZZTEST-S', ''), '정산확인');
ck('E5 요금 미등록 → 정산 만들지 않음', hotelSettleState('ZZTEST-E5', 'ZZTEST-S').'/'.(syncHotelSettleFromAssign('ZZTEST-E5', 'ZZTEST-S') != '' ? 'msg' : '').'/'.hotelSettleState('ZZTEST-E5', 'ZZTEST-S'), 'NONE/msg/NONE');

mysql_query("ROLLBACK", $dbConn);
$left = q1("SELECT (SELECT COUNT(*) FROM hotel_assign WHERE grand_eCode LIKE 'ZZTEST%') + (SELECT COUNT(*) FROM hotel_settle WHERE grand_eCode LIKE 'ZZTEST%')
            + (SELECT COUNT(*) FROM hotel_settleetc WHERE grand_eCode LIKE 'ZZTEST%') + (SELECT COUNT(*) FROM hotel_settlesum WHERE grand_eCode LIKE 'ZZTEST%') c");
echo "\n테스트 데이터 롤백 후 남은 행: {$left['c']}\n";
echo $fail ? "\n실패 {$fail}건\n" : "\n전부 통과\n";
exit($fail ? 1 : 0);
