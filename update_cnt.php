<?php
// 호텔배정 방갯수만 수정 (hotel_assign_m.php [업데이트] 버튼 AJAX) → 호텔정산 자동 반영. JSON 응답
include("include/inc_base.php");
header('Content-Type: application/json; charset=utf-8');

function uc_out($status, $message) { echo json_encode(array('status' => $status, 'message' => $message)); exit(); }

if (empty($_COOKIE['MEMLOGIN_ADMIN_PURUN']) || empty($user_dbinfo['userid'])) uc_out('error', '로그인이 필요합니다.');
if (!isset($_POST['seq_no'], $_POST['pcnt'])) uc_out('error', '필수 데이터가 전송되지 않았습니다.');

$seq_no = $_POST['seq_no'];
$pcnt = trim($_POST['pcnt']);
$sub_eCode = isset($_POST['sub_eCode']) ? trim($_POST['sub_eCode']) : '';
if (!ctype_digit((string)$seq_no)) uc_out('error', '유효하지 않은 seq_no 입니다.');
// 푸른은 방갯수 0.5 단위 입력 (hotel_assign.pcnt decimal(12,2))
if (!is_numeric($pcnt) || (float)$pcnt <= 0 || (float)$pcnt > 9999) uc_out('error', '방갯수는 0보다 큰 숫자여야 합니다.');

$seq_no = (int)$seq_no;
$pcnt = round((float)$pcnt, 2);
if (!mysql_query("UPDATE hotel_assign SET pcnt = '$pcnt' WHERE seq_no = $seq_no", $dbConn)) {
    uc_out('error', '업데이트 실행 오류: ' . mysql_error($dbConn));
}
$message = mysql_affected_rows($dbConn) > 0
    ? '성공적으로 업데이트되었습니다. (' . $sub_eCode . ')'
    : '데이터 변경사항이 없거나 해당 레코드를 찾을 수 없습니다. (' . $sub_eCode . ')';

// 방갯수 변경 → 호텔정산 자동 반영 (호텔등록 기간별 요금, 담당자 저장분은 제외)
$hr_row = mysql_fetch_assoc(mysql_query("SELECT grand_eCode, sub_eCode FROM hotel_assign WHERE seq_no = $seq_no", $dbConn));
if ($hr_row) {
    $hr_sync = syncHotelSettleFromAssign($hr_row['grand_eCode'], $hr_row['sub_eCode']);
    if ($hr_sync != '') $message .= "\n" . $hr_sync;
}
uc_out('success', $message);
