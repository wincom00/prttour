<?php
// guide_save1.php 로그인·가이드 권한검사 검증 — CLI 전용. 실행: php tests/guide_save1_check.php
// ※ guide_save1.php 는 include/dbconn.php(운영 DB)를 include 하므로, include_path 를 임시 스텁 폴더로 돌려
//   로컬 127.0.0.1 / prtadmindb 에 붙인다. 케이스마다 별도 프로세스 + 트랜잭션 → 종료 시 ROLLBACK, 흔적 없음.
if (PHP_SAPI !== 'cli') { header('HTTP/1.1 404 Not Found'); exit; }
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
$root = realpath(__DIR__.'/..');
$stub = sys_get_temp_dir().'/guide_save1_stub';

if (($argv[1] ?? '') === 'case') {
    // ── 케이스 1건 실행 (자식 프로세스) ──
    define('DATA_CHANGE_LOG_DIR', sys_get_temp_dir().'/guide_save1_check_log');
    $c = json_decode(base64_decode($argv[2]), true);   // Windows escapeshellarg 가 " 를 지워서 base64 로 전달
    set_include_path($stub);
    require $stub.'/include/dbconn.php';
    mysql_query("START TRANSACTION", $dbConn);
    $G = $c['guide']; $X = 'zz-not-me';
    mysql_query("INSERT INTO tour_guide (grand_eCode, sub_eCode, guide_id, stDate) VALUES
        ('ZZTEST-G','ZZTEST-S1','$G','2026-01-01'), ('ZZTEST-G','ZZTEST-S2','$G','2026-01-01'), ('ZZTEST-X','ZZTEST-SX','$X','2026-01-01')", $dbConn);
    mysql_query("INSERT INTO guide_setmaster (settle_code, grand_eCode, sub_eCode, reg_status, finance_st, ceo_st, report_st, check_out, report_date, finance_date, check_date, wdate) VALUES
        ('ZZTEST-C1','ZZTEST-G','ZZTEST-S1','COMPLETE','','','','',now(),NULL,NULL,now()),
        ('ZZTEST-C2','ZZTEST-G','ZZTEST-S2','COMPLETE','V','','','',now(),now(),NULL,now()),
        ('ZZTEST-OTH','ZZTEST-X','ZZTEST-SX','DONE','','','','',NULL,NULL,NULL,now())", $dbConn);
    register_shutdown_function(function () use ($dbConn) {
        $r = mysql_fetch_assoc(mysql_query("SELECT reg_status, finance_st FROM guide_setmaster WHERE settle_code='ZZTEST-C1'", $dbConn));
        echo '|C1='.($r ? $r['reg_status'].','.$r['finance_st'] : 'none');
        mysql_query("ROLLBACK", $dbConn);
    });
    if ($c['user'] !== '') $_COOKIE['MEMLOGIN_ADMIN_PURUN'] = base64_encode(serialize(array('user_id' => $c['user'])));
    $_POST = $c['post'];
    include $root.'/guide_save1.php';
    exit;
}

// ── 스텁 include 폴더 (dbconn 만 로컬 접속으로 교체, 나머지는 실제 파일) ──
@mkdir($stub.'/include', 0777, true);
$inc = str_replace('\\', '/', $root).'/include/';
file_put_contents($stub.'/include/dbconn.php', '<?php
require_once "'.$inc.'mysql_compat.php";
$db_name = "'.(getenv('GUIDE_CHECK_DB') ?: 'prtadmindb').'";
if (empty($dbConn)) {   // guide_save1 이 다시 include 해도 같은 연결(=같은 트랜잭션) 유지
    $dbConn = mysql_connect("127.0.0.1", "root", "") or die("로컬 MySQL 접속 실패");
    mysql_select_db($db_name);
    mysql_query("SET NAMES utf8mb4");
}
if (!function_exists("dbq")) { function dbq($sql){ global $dbConn; return mysql_query($sql,$dbConn); } }
if (!function_exists("esc")) { function esc($s){ return mysql_real_escape_string($s); } }
');
file_put_contents($stub.'/include/func_list.php', '<?php require_once "'.$inc.'func_list.php";');
file_put_contents($stub.'/include/purun_func.php', '<?php require_once "'.$inc.'purun_func.php";');

// 로컬 DB 의 실제 가이드/어드민 계정 1명씩 (비밀번호는 쓰지 않는다 — guide_save1 은 쿠키의 user_id 만 해석)
require $stub.'/include/dbconn.php';
$guide = mysql_fetch_assoc(mysql_query("SELECT userid FROM member_list WHERE division='guide' LIMIT 1"))['userid'];
$admin = mysql_fetch_assoc(mysql_query("SELECT userid FROM member_list WHERE division='admin' LIMIT 1"))['userid'];
if (!$guide || !$admin) exit("로컬 DB 에 guide/admin 계정이 없습니다\n");

$ev1 = array('grand_eCode' => 'ZZTEST-G', 'sub_eCode' => 'ZZTEST-S1', 'pcode' => 'ZZTEST', 'stDate' => '2026-01-01');   // 화면 hidden 값과 동일하게
$cases = array(
    array('비로그인 → 차단',                   '',     $ev1 + array('mode' => 'save', 'settle_code' => ''),            '0/로그인이 필요합니다.|C1=COMPLETE,'),
    array('가이드: 남의 행사 저장 → 차단',      $guide, array('grand_eCode' => 'ZZTEST-X', 'sub_eCode' => 'ZZTEST-SX', 'pcode' => 'ZZTEST', 'stDate' => '2026-01-01', 'mode' => 'save', 'settle_code' => ''), '0/권한이 없습니다.|C1=COMPLETE,'),
    array('가이드: 회계확인 시도 → 차단',       $guide, $ev1 + array('mode' => 'finance', 'settle_code' => 'ZZTEST-C1'), '0/권한이 없습니다.|C1=COMPLETE,'),
    array('가이드: 남의 정산코드 끼워넣기 → 차단', $guide, $ev1 + array('mode' => 'delete', 'settle_code' => 'ZZTEST-OTH'), '0/권한이 없습니다.|C1=COMPLETE,'),
    array('가이드: 제출완료 건 수정 → 차단',     $guide, $ev1 + array('mode' => 'save', 'settle_code' => 'ZZTEST-C1'),   '0/제출완료된 정산은 수정할 수 없습니다.|C1=COMPLETE,'),
    array('가이드: 회계확인된 건 제출취소 → 차단', $guide, array('grand_eCode' => 'ZZTEST-G', 'sub_eCode' => 'ZZTEST-S2', 'pcode' => 'ZZTEST', 'stDate' => '2026-01-01', 'mode' => 'repcan', 'settle_code' => 'ZZTEST-C2'), '0/회계확인 전의 제출완료 건만 제출취소할 수 있습니다.|C1=COMPLETE,'),
    array('가이드: 회계확인 전 제출취소 → 허용',  $guide, $ev1 + array('mode' => 'repcan', 'settle_code' => 'ZZTEST-C1'), '1/|C1=,'),
    array('어드민: 회계확인 → 허용',            $admin, $ev1 + array('mode' => 'finance', 'settle_code' => 'ZZTEST-C1'), '1/|C1=COMPLETE,V'),
);

$fail = 0;
foreach ($cases as $c) {
    $arg = base64_encode(json_encode(array('user' => $c[1], 'guide' => $guide, 'post' => $c[2])));
    $out = trim(shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' case '.escapeshellarg($arg).' 2>&1'));
    $ok = ($out === $c[3]);
    if (!$ok) $fail++;
    printf("  %-4s %-40s 결과 %s%s\n", $ok ? 'OK' : 'FAIL', $c[0], $out, $ok ? '' : '   (기대 '.$c[3].')');
}
$left = mysql_fetch_assoc(mysql_query("SELECT (SELECT COUNT(*) FROM tour_guide WHERE grand_eCode LIKE 'ZZTEST%') + (SELECT COUNT(*) FROM guide_setmaster WHERE settle_code LIKE 'ZZTEST%') c"));
echo "\n테스트 데이터 롤백 후 남은 행: {$left['c']}\n";
echo $fail ? "\n실패 {$fail}건\n" : "\n전부 통과\n";
exit($fail ? 1 : 0);
