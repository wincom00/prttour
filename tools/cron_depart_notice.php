<?php
/* *********************************************************
   출발안내 자동메일 (CLI 전용, 하루 1회 cron)
   - 고객: 출발 2일 전, 확정(DONE) 로컬상품 예약자에게 출발 안내
   - 가이드: 출발 1일 전, 배정 가이드(메인/서브)에게 다음날 일정 + 명단
   - 성공 건은 logs/depart_notice/YYYY-MM.jsonl 기록으로 재발송하지 않는다
   - logs/depart_notice/STOP 파일이 있으면 아무것도 보내지 않고 종료

   사용법:
     php tools/cron_depart_notice.php --dry-run            대상과 제목만 출력 (발송/기록 없음)
     php tools/cron_depart_notice.php --to=me@example.com  모든 메일을 이 주소로 우회 (test 기록)
     php tools/cron_depart_notice.php --date=2026-10-01    기준일(오늘) 지정
     php tools/cron_depart_notice.php --only=customer|guide
   crontab 예 (서버 TZ가 America/New_York 일 때):
     0 10 * * * cd /var/www/html && php tools/cron_depart_notice.php >> logs/depart_notice/cron.log 2>&1
********************************************************** */

if (php_sapi_name() !== 'cli') {
	header('HTTP/1.1 403 Forbidden');
	exit;
}

$dn_opts = getopt('', array('dry-run', 'to:', 'date:', 'only:'));

chdir(dirname(__DIR__));
include dirname(__DIR__) . '/include/inc_base.php';
while (ob_get_level() > 0) ob_end_flush();   // inc_base 의 ob_start 해제 (진행상황 바로 출력)
include dirname(__DIR__) . '/include/depart_notice_lib.php';

$dn_dry   = isset($dn_opts['dry-run']);
$dn_to    = isset($dn_opts['to']) ? trim($dn_opts['to']) : '';
$dn_only  = isset($dn_opts['only']) ? $dn_opts['only'] : '';
$dn_today = isset($dn_opts['date']) ? $dn_opts['date'] : date('Y-m-d');
$dn_max   = 300;   // 1회 실행 최대 발송 건수 (오작동 대비)

if (!dn_valid_date($dn_today)) { echo "잘못된 --date 값\n"; exit(1); }
if ($dn_to !== '' && !filter_var($dn_to, FILTER_VALIDATE_EMAIL)) { echo "잘못된 --to 값\n"; exit(1); }

$dn_dir = dn_log_dir();
if (!is_dir($dn_dir)) @mkdir($dn_dir, 0775, true);
if (is_file($dn_dir . '/STOP')) { echo date('Y-m-d H:i:s') . " STOP 파일 있음 - 종료\n"; exit(0); }

// 동시 실행 방지
$dn_lock = @fopen($dn_dir . '/cron.lock', 'c');
if (!$dn_lock || !flock($dn_lock, LOCK_EX | LOCK_NB)) { echo date('Y-m-d H:i:s') . " 이미 실행 중 - 종료\n"; exit(0); }

$dn_cust_date  = date('Y-m-d', strtotime($dn_today . ' +2 day'));
$dn_guide_date = date('Y-m-d', strtotime($dn_today . ' +1 day'));
$dn_sent = dn_sent_map();
$dn_sum  = array('sent' => 0, 'fail' => 0, 'skip' => 0, 'already' => 0);
$dn_fail_lines = array();
$dn_count = 0;

echo date('Y-m-d H:i:s') . " 시작 기준일=$dn_today" . ($dn_dry ? ' [DRY-RUN]' : '') . ($dn_to !== '' ? " [TEST → $dn_to]" : '') . "\n";

// 메일 1통 발송 + 기록 ($keys: 이 메일에 포함된 발송키들, 기록은 키마다 남긴다)
function dn_log_keys($type, $keys, $rec) {
	foreach ($keys as $k) {
		$rec['type'] = $type;
		$rec['key']  = $k;
		dn_log_append($rec);
	}
}

function dn_send_one($type, $keys, $email, $mail, $label) {
	global $dn_dry, $dn_to, $dn_sent, $dn_sum, $dn_fail_lines, $dn_count, $dn_max;

	// 아직 성공 기록이 없는 키만 남긴다 (전부 발송됐으면 건너뜀)
	if ($dn_to === '') {
		$todo = array();
		foreach ($keys as $k) {
			if (!(isset($dn_sent[$type][$k]) && $dn_sent[$type][$k]['status'] === 'sent')) $todo[] = $k;
		}
		if (!$todo) { $dn_sum['already']++; return; }
		$keys = $todo;
	}
	if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$dn_sum['skip']++;
		$dn_fail_lines[] = "[이메일없음] $label";
		echo "  SKIP  $label (이메일 없음/형식오류: $email)\n";
		if (!$dn_dry && $dn_to === '') dn_log_keys($type, $keys, array('email' => $email, 'status' => 'skip', 'reason' => 'invalid email'));
		return;
	}
	if ($dn_count >= $dn_max) {
		$dn_sum['skip']++;
		echo "  SKIP  $label (1회 최대 {$dn_max}건 초과)\n";
		return;
	}
	$dn_count++;

	if ($dn_dry) {
		echo "  DRY   $label → $email | {$mail['subject']}\n";
		$dn_sum['sent']++;
		return;
	}

	$rcpt = ($dn_to !== '') ? $dn_to : $email;
	$subj = ($dn_to !== '') ? '[TEST ' . $email . '] ' . $mail['subject'] : $mail['subject'];
	$ret  = mailsend_h($rcpt, $subj, $mail['html']);
	$ok   = is_array($ret) ? !empty($ret['ok']) : ($ret === true);
	$err  = (is_array($ret) && isset($ret['error'])) ? $ret['error'] : '';

	$rec = array('email' => $email, 'status' => $ok ? 'sent' : 'fail', 'subject' => $mail['subject']);
	if ($err !== '') $rec['error'] = $err;
	if ($dn_to !== '') { $rec['test'] = 1; $rec['to'] = $dn_to; }
	dn_log_keys($type, $keys, $rec);

	if ($ok) {
		$dn_sum['sent']++;
		echo "  SENT  $label → $rcpt\n";
	} else {
		$dn_sum['fail']++;
		$dn_fail_lines[] = "[발송실패] $label : $err";
		echo "  FAIL  $label → $rcpt : $err\n";
	}
}

if ($dn_only === '' || $dn_only === 'customer') {
	$items  = dn_customer_targets($dn_cust_date);
	$groups = dn_customer_groups($items);
	echo "고객 출발안내 ($dn_cust_date 출발) 예약 " . count($items) . "건 → 메일 " . count($groups) . "통\n";
	foreach ($groups as $g) {
		$keys = array(); $codes = array();
		foreach ($g['items'] as $t) { $keys[] = $t['key']; $codes[] = $t['reserveCode'] . '/' . $t['p_code']; }
		dn_send_one('customer', $keys, $g['email'], dn_customer_mail($g), $g['name'] . ' [' . implode(', ', $codes) . ']');
	}
}

if ($dn_only === '' || $dn_only === 'guide') {
	$targets = dn_guide_targets($dn_guide_date);
	echo "가이드 일정 ($dn_guide_date 출발) 대상 " . count($targets) . "명\n";
	foreach ($targets as $g) {
		dn_send_one('guide', array($g['key']), $g['email'], dn_guide_mail($g), "가이드 {$g['name']}({$g['guide_id']})");
	}
}

$dn_line = "발송 {$dn_sum['sent']} / 실패 {$dn_sum['fail']} / 건너뜀 {$dn_sum['skip']} / 이미발송 {$dn_sum['already']}";
echo date('Y-m-d H:i:s') . " 완료 - $dn_line\n";

// 관리자 요약 메일 (보낼 게 있었을 때만)
if (!$dn_dry && ($dn_sum['sent'] + $dn_sum['fail'] + $dn_sum['skip']) > 0) {
	$body = '<p>기준일 ' . dn_esc($dn_today) . ' · 고객안내 ' . dn_esc($dn_cust_date) . ' 출발 · 가이드일정 ' . dn_esc($dn_guide_date) . ' 출발</p>'
		. '<p><b>' . dn_esc($dn_line) . '</b></p>';
	if ($dn_fail_lines) {
		$body .= '<p>확인 필요:</p><ul>';
		foreach ($dn_fail_lines as $l) $body .= '<li>' . dn_esc($l) . '</li>';
		$body .= '</ul>';
	}
	$rcpt = ($dn_to !== '') ? $dn_to : DN_ADMIN_EMAIL;
	mailsend_h($rcpt, '[출발안내 자동발송] ' . $dn_today . ' 결과 - ' . $dn_line, dn_mail_wrap('출발안내 자동발송 결과', $body));
}

flock($dn_lock, LOCK_UN);
fclose($dn_lock);
