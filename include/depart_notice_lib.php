<?php
/* *********************************************************
   출발 전 체크리스트 / 출발안내 자동메일 공통 로직
   - depart_checklist.php (화면), tools/cron_depart_notice.php (cron) 에서 include
   - inc_base.php 이후에 include 한다 ($dbConn, mailsend_h 사용)
   - 발송이력은 DB가 아니라 logs/depart_notice/YYYY-MM.jsonl 에 남긴다
********************************************************** */

if (!defined('DN_ADMIN_EMAIL')) define('DN_ADMIN_EMAIL', 'online@prttour.com');
// 메일 하단 문의처 (전화번호 확정되면 여기만 고친다)
if (!defined('DN_CONTACT_HTML')) define('DN_CONTACT_HTML', '푸른투어 · online@prttour.com');

function dn_log_dir() {
	return dirname(__DIR__) . '/logs/depart_notice';
}

function dn_esc($v) {
	return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// 상품명에 <span style=...> 같은 태그가 섞여 있어 텍스트만 뽑는다
function dn_text($html) {
	return trim(html_entity_decode(strip_tags((string)$html), ENT_QUOTES, 'UTF-8'));
}

function dn_rows($sql) {
	global $dbConn;
	$rows = array();
	$rst = mysql_query($sql, $dbConn);
	if ($rst) while ($row = mysql_fetch_assoc($rst)) $rows[] = $row;
	return $rows;
}

function dn_is_transfer($p_code) {
	return preg_match('/PICKUP|PICUP|SENDING/i', (string)$p_code) ? true : false;
}

function dn_valid_date($d) {
	return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) ? true : false;
}

/* ============ 발송이력 (JSONL) ============ */

function dn_log_append($rec) {
	$dir = dn_log_dir();
	if (!is_dir($dir)) @mkdir($dir, 0775, true);
	$rec['logged_at'] = date('Y-m-d H:i:s');
	$line = json_encode($rec, JSON_UNESCAPED_UNICODE) . "\n";
	return @file_put_contents($dir . '/' . date('Y-m') . '.jsonl', $line, FILE_APPEND | LOCK_EX) !== false;
}

// [type][key] => 마지막 기록. 이번 달 + 지난 달만 읽는다 (D-2 발송이라 충분)
// test(--to 우회발송) 기록은 실제 발송으로 치지 않는다
function dn_sent_map() {
	$map = array();
	$dir = dn_log_dir();
	$months = array(date('Y-m', strtotime('first day of last month')), date('Y-m'));
	foreach ($months as $ym) {
		$file = $dir . '/' . $ym . '.jsonl';
		if (!is_file($file)) continue;
		$fh = @fopen($file, 'r');
		if (!$fh) continue;
		while (($line = fgets($fh)) !== false) {
			$rec = json_decode($line, true);
			if (!is_array($rec) || !empty($rec['test'])) continue;
			$type = isset($rec['type']) ? $rec['type'] : '';
			$key  = isset($rec['key']) ? $rec['key'] : '';
			if ($type === '' || $key === '') continue;
			// 한 번이라도 성공했으면 성공 기록을 유지
			if (isset($map[$type][$key]) && $map[$type][$key]['status'] === 'sent') continue;
			$map[$type][$key] = $rec;
		}
		fclose($fh);
	}
	return $map;
}

function dn_customer_key($reserveCode, $p_code, $stDate) {
	return $reserveCode . '|' . $p_code . '|' . $stDate;
}

function dn_guide_key($guide_id, $stDate) {
	return $guide_id . '|' . $stDate;
}

/* ============ 조회 헬퍼 ============ */

// 취소되지 않은 예약에 연결된 tour_car 행인지 (guide_assign_current_state.php 와 같은 기준)
function dn_active_car_cond($alias) {
	return "EXISTS (SELECT 1 FROM reserve_info ri
			WHERE ri.reserveCode = {$alias}.reserveCode
			AND ri.p_code = {$alias}.p_code
			AND ri.stDate = {$alias}.stDate
			AND ri.rev_status != 'CANCEL')";
}

// 미팅장소: reserve_info.meet_area → base_pick(M) / product_hotel, 없으면 여행자 pick_area("CODE/7:30 AM")
function dn_meeting($meet_area, $reserveCode) {
	static $cache = array();
	$code = trim((string)$meet_area);
	$time = '';
	if ($code === '') {
		$rc = mysql_real_escape_string($reserveCode);
		$rows = dn_rows("SELECT pick_area FROM reserve_traveler WHERE reserveCode='$rc' AND pick_area<>'' ORDER BY seqint ASC LIMIT 1");
		if ($rows) {
			$parts = explode('/', $rows[0]['pick_area'], 2);
			$code = trim($parts[0]);
			$time = isset($parts[1]) ? trim($parts[1]) : '';
		}
	}
	if ($code === '') return null;

	if (!isset($cache[$code])) {
		$c = mysql_real_escape_string($code);
		$rows = dn_rows("SELECT pick_name, pick_time, pick_addr FROM base_pick WHERE pick_m='M' AND pick_code='$c' LIMIT 1");
		if ($rows) {
			$cache[$code] = array('name' => $rows[0]['pick_name'], 'time' => $rows[0]['pick_time'], 'addr' => $rows[0]['pick_addr']);
		} else {
			$rows = dn_rows("SELECT h_name FROM product_hotel WHERE h_code='$c' LIMIT 1");
			$cache[$code] = $rows ? array('name' => $rows[0]['h_name'], 'time' => '', 'addr' => '') : array('name' => $code, 'time' => '', 'addr' => '');
		}
	}
	$m = $cache[$code];
	if ($time !== '') $m['time'] = $time;
	return $m;
}

function dn_guide_member($userid) {
	static $cache = array();
	if ($userid === '' || $userid === null) return null;
	if (!isset($cache[$userid])) {
		$u = mysql_real_escape_string($userid);
		$rows = dn_rows("SELECT userid, kor_name, eng_name, company_email FROM member_list WHERE userid='$u' LIMIT 1");
		$cache[$userid] = $rows ? $rows[0] : array('userid' => $userid, 'kor_name' => $userid, 'eng_name' => '', 'company_email' => '');
	}
	return $cache[$userid];
}

// 예약 1건에 배정된 가이드 (차량배정 → 같은 버스의 tour_guide)
function dn_guides_for_reserve($reserveCode, $p_code, $stDate) {
	$rc = mysql_real_escape_string($reserveCode);
	$pc = mysql_real_escape_string($p_code);
	$sd = mysql_real_escape_string($stDate);
	$rows = dn_rows("SELECT DISTINCT g.guide_id, g.g_tel, g.bus_num
		FROM tour_car c, tour_guide g
		WHERE c.reserveCode='$rc' AND c.p_code='$pc' AND c.stDate='$sd'
		AND g.grand_eCode=c.grand_eCode AND g.sub_eCode=c.sub_eCode
		AND g.p_code=c.p_code AND g.stDate=c.stDate AND g.bus_num=c.bus_num
		AND g.guide_id<>''");
	$out = array();
	foreach ($rows as $r) {
		$m = dn_guide_member($r['guide_id']);
		$out[] = array('name' => $m['kor_name'] != '' ? $m['kor_name'] : $r['guide_id'], 'tel' => $r['g_tel'], 'bus_num' => $r['bus_num']);
	}
	return $out;
}

/* ============ 발송 대상 ============ */

// 직판 예약만 (rand_id = 거래처/랜드사 코드가 있으면 거래처 예약 → 고객 안내메일 제외)
function dn_direct_cond($alias) {
	return "({$alias}.rand_id = '' OR {$alias}.rand_id IS NULL)
		AND ({$alias}.grand_revNo = '' OR {$alias}.grand_revNo IS NULL OR NOT EXISTS (
			SELECT 1 FROM reserve_info dx WHERE dx.grand_revNo = {$alias}.grand_revNo AND dx.rand_id <> ''))";
}

// 고객 출발안내: 해당일 출발, 확정(DONE) 직판 로컬상품 투어 예약 (공항픽업/샌딩 행 제외)
function dn_customer_targets($stDate) {
	$sd = mysql_real_escape_string($stDate);
	$rows = dn_rows("SELECT r.reserveCode, r.grand_revNo, r.parent, r.p_code, r.stDate, r.p_cnt,
			r.book_pri, r.book_email, r.meet_area, p.p_name
		FROM reserve_info r
		JOIN product_master p ON p.p_code = r.p_code
		WHERE r.stDate = '$sd' AND r.rev_status = 'DONE'
		AND (r.dis_code = '' OR r.dis_code IS NULL)
		AND p.p_type = '1'
		AND " . dn_direct_cond('r') . "
		ORDER BY r.p_code, r.reserveCode");
	$out = array();
	foreach ($rows as $r) {
		if (dn_is_transfer($r['p_code'])) continue;
		$email = trim($r['book_email']);
		$name  = $r['book_pri'];
		// SUB 행에 예약자 정보가 없으면 같은 예약의 MAIN 행에서 가져온다
		if ($email === '' && $r['grand_revNo'] !== '') {
			$gr = mysql_real_escape_string($r['grand_revNo']);
			$m = dn_rows("SELECT book_pri, book_email FROM reserve_info WHERE grand_revNo='$gr' AND parent='MAIN' LIMIT 1");
			if ($m) { $email = trim($m[0]['book_email']); if ($name == '') $name = $m[0]['book_pri']; }
		}
		$out[] = array(
			'key'         => dn_customer_key($r['reserveCode'], $r['p_code'], $r['stDate']),
			'reserveCode' => $r['reserveCode'],
			'p_code'      => $r['p_code'],
			'p_name'      => dn_text($r['p_name']),
			'stDate'      => $r['stDate'],
			'p_cnt'       => $r['p_cnt'],
			'name'        => $name,
			'email'       => $email,
			'meeting'     => dn_meeting($r['meet_area'], $r['reserveCode']),
			'guides'      => dn_guides_for_reserve($r['reserveCode'], $r['p_code'], $r['stDate']),
		);
	}
	return $out;
}

// 같은 날 같은 이메일로 가는 예약(여러 상품)은 메일 1통으로 묶는다
function dn_customer_groups($items) {
	$groups = array();
	foreach ($items as $t) {
		$gk = filter_var($t['email'], FILTER_VALIDATE_EMAIL) ? strtolower($t['email']) : 'noemail|' . $t['reserveCode'];
		if (!isset($groups[$gk])) {
			$groups[$gk] = array('email' => $t['email'], 'name' => $t['name'], 'stDate' => $t['stDate'], 'items' => array());
		}
		$groups[$gk]['items'][] = $t;
	}
	return array_values($groups);
}

// 가이드 일정: 해당일 출발 행사에 배정된 가이드(메인/서브)별 묶음
function dn_guide_targets($stDate) {
	$sd = mysql_real_escape_string($stDate);
	$rows = dn_rows("SELECT a.grand_eCode, a.sub_eCode, a.p_code, a.stDate, a.bus_num, a.guide_id, a.sguide_id, p.p_name
		FROM tour_guide a
		LEFT JOIN product_master p ON p.p_code = a.p_code
		WHERE a.stDate = '$sd'
		AND EXISTS (SELECT 1 FROM tour_car c WHERE c.grand_eCode=a.grand_eCode AND c.sub_eCode=a.sub_eCode
			AND c.p_code=a.p_code AND c.stDate=a.stDate AND c.bus_num=a.bus_num AND " . dn_active_car_cond('c') . ")
		ORDER BY a.p_code, a.bus_num");
	$out = array();
	foreach ($rows as $r) {
		$ge = mysql_real_escape_string($r['grand_eCode']);
		$se = mysql_real_escape_string($r['sub_eCode']);
		$pc = mysql_real_escape_string($r['p_code']);
		$bn = mysql_real_escape_string($r['bus_num']);
		$pax = dn_rows("SELECT c.rev_nm, c.reserveCode, ri.book_pri, ri.book_phone, ri.meet_area
			FROM tour_car c
			JOIN reserve_info ri ON ri.reserveCode=c.reserveCode AND ri.p_code=c.p_code AND ri.stDate=c.stDate AND ri.rev_status!='CANCEL'
			WHERE c.grand_eCode='$ge' AND c.sub_eCode='$se' AND c.p_code='$pc' AND c.stDate='$sd' AND c.bus_num='$bn'
			ORDER BY c.reserveCode, c.seq_no");
		foreach ($pax as $i => $x) {
			$m = dn_meeting($x['meet_area'], $x['reserveCode']);
			$pax[$i]['meeting'] = $m ? trim($m['name'] . ' ' . $m['time']) : '';
		}
		$tour = array('p_code' => $r['p_code'], 'p_name' => dn_text($r['p_name']), 'bus_num' => $r['bus_num'], 'role' => '', 'pax' => $pax);

		foreach (array('guide_id' => '메인', 'sguide_id' => '서브') as $col => $role) {
			$gid = trim($r[$col]);
			if ($gid === '') continue;
			if (!isset($out[$gid])) {
				$m = dn_guide_member($gid);
				$out[$gid] = array(
					'key'      => dn_guide_key($gid, $stDate),
					'guide_id' => $gid,
					'name'     => $m['kor_name'] != '' ? $m['kor_name'] : $gid,
					'email'    => trim($m['company_email']),
					'stDate'   => $stDate,
					'tours'    => array(),
				);
			}
			$tour['role'] = $role;
			$out[$gid]['tours'][] = $tour;
		}
	}
	return $out;
}

/* ============ 메일 본문 ============ */

function dn_mail_wrap($title, $body) {
	return '<div style="font-family:Arial,\'Malgun Gothic\',sans-serif;font-size:14px;color:#222;max-width:640px;margin:0 auto;">'
		. '<div style="border-bottom:2px solid #1d6fb8;padding:12px 0;margin-bottom:16px;font-size:18px;font-weight:bold;color:#1d6fb8;">' . dn_esc($title) . '</div>'
		. $body
		. '<div style="margin-top:24px;padding-top:12px;border-top:1px solid #ddd;font-size:12px;color:#777;">' . DN_CONTACT_HTML . '</div>'
		. '</div>';
}

function dn_mail_row($label, $value_html) {
	return '<tr><th style="text-align:left;background:#f5f7fa;padding:8px 10px;border:1px solid #e1e5ea;width:130px;font-weight:normal;color:#555;">' . dn_esc($label) . '</th>'
		. '<td style="padding:8px 10px;border:1px solid #e1e5ea;">' . $value_html . '</td></tr>';
}

// $g = dn_customer_groups() 의 한 그룹 (같은 고객, 같은 출발일, 상품 1개 이상)
function dn_customer_mail($g) {
	$dateTxt = date('Y년 n월 j일', strtotime($g['stDate'])) . ' (' . array('일','월','화','수','목','금','토')[date('w', strtotime($g['stDate']))] . ')';

	$tables = '';
	$names = array();
	foreach ($g['items'] as $t) {
		$names[] = $t['p_name'];
		$tables .= dn_customer_item_table($t, $dateTxt);
	}

	$body = '<p>' . dn_esc($g['name']) . ' 고객님, 안녕하세요.<br>예약하신 여행의 출발이 다가와 일정을 안내해 드립니다.</p>'
		. $tables
		. '<p style="color:#555;">미팅 시간 10분 전까지 도착해 주세요. 신분증(여권)을 꼭 지참해 주시기 바랍니다.<br>'
		. '일정 변경이나 문의 사항은 이 메일로 회신해 주세요.</p>';

	$subjName = $names[0] . (count($names) > 1 ? ' 외 ' . (count($names) - 1) . '건' : '');
	return array(
		'subject' => '[푸른투어] 출발 안내 - ' . $subjName . ' (' . $g['stDate'] . ')',
		'html'    => dn_mail_wrap('출발 안내', $body),
	);
}

function dn_customer_item_table($t, $dateTxt) {
	if ($t['meeting']) {
		$meet = '<b>' . dn_esc($t['meeting']['name']) . '</b>';
		if ($t['meeting']['time'] !== '') $meet .= ' / <b style="color:#c0392b;">' . dn_esc($t['meeting']['time']) . '</b>';
		if ($t['meeting']['addr'] !== '') $meet .= '<br><span style="color:#555;">' . dn_esc($t['meeting']['addr']) . '</span>';
	} else {
		$meet = '담당자가 별도로 안내해 드립니다.';
	}

	if ($t['guides']) {
		$g = array();
		foreach ($t['guides'] as $x) $g[] = dn_esc($x['name']) . ($x['tel'] !== '' ? ' · ' . dn_esc($x['tel']) : '');
		$guide = implode('<br>', $g);
	} else {
		$guide = '출발 전 별도로 안내해 드립니다.';
	}

	return '<table style="border-collapse:collapse;width:100%;margin:12px 0;">'
		. dn_mail_row('예약번호', dn_esc($t['reserveCode']))
		. dn_mail_row('상품명', dn_esc($t['p_name']))
		. dn_mail_row('출발일', dn_esc($dateTxt))
		. dn_mail_row('인원', dn_esc($t['p_cnt']) . '명')
		. dn_mail_row('미팅장소 / 시간', $meet)
		. dn_mail_row('담당 가이드', $guide)
		. '</table>';
}

function dn_guide_mail($g) {
	$dateTxt = date('Y년 n월 j일', strtotime($g['stDate'])) . ' (' . array('일','월','화','수','목','금','토')[date('w', strtotime($g['stDate']))] . ')';
	$body = '<p>' . dn_esc($g['name']) . ' 가이드님, ' . dn_esc($dateTxt) . ' 배정 일정입니다.</p>';

	foreach ($g['tours'] as $t) {
		$body .= '<div style="margin:18px 0 6px;font-weight:bold;">' . dn_esc($t['p_name']) . ' <span style="color:#777;font-weight:normal;">(' . dn_esc($t['p_code'])
			. ' · ' . dn_esc($t['bus_num']) . '호차 · ' . dn_esc($t['role']) . ' · ' . count($t['pax']) . '명)</span></div>'
			. '<table style="border-collapse:collapse;width:100%;font-size:13px;">'
			. '<tr style="background:#f5f7fa;">'
			. '<th style="border:1px solid #e1e5ea;padding:6px;">No</th>'
			. '<th style="border:1px solid #e1e5ea;padding:6px;">여행자</th>'
			. '<th style="border:1px solid #e1e5ea;padding:6px;">예약자 / 연락처</th>'
			. '<th style="border:1px solid #e1e5ea;padding:6px;">미팅장소</th>'
			. '<th style="border:1px solid #e1e5ea;padding:6px;">예약번호</th></tr>';
		$no = 1;
		foreach ($t['pax'] as $p) {
			$body .= '<tr>'
				. '<td style="border:1px solid #e1e5ea;padding:6px;text-align:center;">' . $no++ . '</td>'
				. '<td style="border:1px solid #e1e5ea;padding:6px;">' . dn_esc($p['rev_nm']) . '</td>'
				. '<td style="border:1px solid #e1e5ea;padding:6px;">' . dn_esc($p['book_pri']) . ($p['book_phone'] != '' ? '<br>' . dn_esc($p['book_phone']) : '') . '</td>'
				. '<td style="border:1px solid #e1e5ea;padding:6px;">' . dn_esc($p['meeting']) . '</td>'
				. '<td style="border:1px solid #e1e5ea;padding:6px;">' . dn_esc($p['reserveCode']) . '</td>'
				. '</tr>';
		}
		$body .= '</table>';
	}
	$body .= '<p style="color:#555;margin-top:16px;">변경 사항은 사무실로 연락 바랍니다.</p>';

	return array(
		'subject' => '[푸른투어] ' . $g['stDate'] . ' 가이드 일정 - ' . $g['name'],
		'html'    => dn_mail_wrap('가이드 일정 안내', $body),
	);
}

/* ============ 체크리스트 ============ */

// 기간 내 출발 행사(상품+출발일)별 점검 결과
function dn_checklist($from, $to) {
	$f = mysql_real_escape_string($from);
	$t = mysql_real_escape_string($to);

	// 예약 (취소 제외)
	$tours = array();
	$rows = dn_rows("SELECT r.p_code, r.stDate, p.p_name, p.p_type,
			COUNT(*) AS rev_cnt, SUM(r.p_cnt) AS pax,
			SUM(r.rev_status='DONE' AND " . dn_direct_cond('r') . ") AS done_cnt,
			SUM((r.meet_area='' OR r.meet_area IS NULL)
				AND NOT EXISTS (SELECT 1 FROM reserve_traveler tv WHERE tv.reserveCode=r.reserveCode AND tv.pick_area<>'')) AS no_meet
		FROM reserve_info r
		LEFT JOIN product_master p ON p.p_code = r.p_code
		WHERE r.stDate BETWEEN '$f' AND '$t' AND r.rev_status != 'CANCEL'
		GROUP BY r.p_code, r.stDate, p.p_name, p.p_type
		ORDER BY r.stDate, r.p_code");
	foreach ($rows as $r) {
		$k = $r['stDate'] . '|' . $r['p_code'];
		$tours[$k] = array(
			'p_code' => $r['p_code'], 'stDate' => $r['stDate'], 'p_name' => dn_text($r['p_name']),
			'p_type' => $r['p_type'], 'transfer' => dn_is_transfer($r['p_code']),
			'rev_cnt' => (int)$r['rev_cnt'], 'pax' => (int)$r['pax'], 'done_cnt' => (int)$r['done_cnt'], 'no_meet' => (int)$r['no_meet'],
			'car_pax' => 0, 'stale_car' => 0, 'buses' => array(), 'guides' => array(),
		);
	}
	if (!$tours) return array();

	// 차량배정 (버스별, 취소예약 잔존 건 별도 집계)
	$rows = dn_rows("SELECT c.p_code, c.stDate, c.sub_eCode, c.bus_num,
			SUM(" . dn_active_car_cond('c') . ") AS act, COUNT(*) AS n
		FROM tour_car c
		WHERE c.stDate BETWEEN '$f' AND '$t'
		GROUP BY c.p_code, c.stDate, c.sub_eCode, c.bus_num");
	foreach ($rows as $r) {
		$k = $r['stDate'] . '|' . $r['p_code'];
		if (!isset($tours[$k])) continue;
		$tours[$k]['car_pax']   += (int)$r['act'];
		$tours[$k]['stale_car'] += (int)$r['n'] - (int)$r['act'];
		if ((int)$r['act'] > 0) {
			$tours[$k]['buses'][$r['sub_eCode'] . '|' . $r['bus_num']] = array('bus_num' => $r['bus_num'], 'guide' => '', 'pax' => (int)$r['act']);
		}
	}

	// 가이드배정 (버스 단위 매칭)
	$rows = dn_rows("SELECT p_code, stDate, sub_eCode, bus_num, guide_id, sguide_id
		FROM tour_guide WHERE stDate BETWEEN '$f' AND '$t' AND guide_id<>''");
	foreach ($rows as $r) {
		$k = $r['stDate'] . '|' . $r['p_code'];
		$bk = $r['sub_eCode'] . '|' . $r['bus_num'];
		if (!isset($tours[$k]['buses'][$bk])) continue;
		$m = dn_guide_member($r['guide_id']);
		$tours[$k]['buses'][$bk]['guide'] = $m['kor_name'] != '' ? $m['kor_name'] : $r['guide_id'];
		$tours[$k]['guides'][$r['guide_id']] = 1;
		if (trim($r['sguide_id']) !== '') $tours[$k]['guides'][trim($r['sguide_id'])] = 1;
	}

	return array_values($tours);
}
