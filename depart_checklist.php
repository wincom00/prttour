<?php
/* *********************************************************
   출발 전 체크리스트
   - 기간 내 출발 행사(상품+출발일)별 차량/가이드/미팅장소 배정 누락과
     출발안내 자동메일(tools/cron_depart_notice.php) 발송현황을 한 화면에 표시
   - ?preview=customer|guide 로 자동메일 본문 미리보기 (발송 안 함)
********************************************************** */

include "include/header.php";

if ($_COOKIE['MEMLOGIN_ADMIN_PURUN'] != "") {
} else {
	echo "<meta http-equiv='refresh' content='0; url=./login.php'>"; exit;
}

include "include/depart_notice_lib.php";

$dc_sdate = (isset($_GET['sdate']) && dn_valid_date($_GET['sdate'])) ? $_GET['sdate'] : date('Y-m-d');
$dc_days  = isset($_GET['days']) ? (int)$_GET['days'] : 3;
if ($dc_days < 1) $dc_days = 1;
if ($dc_days > 14) $dc_days = 14;
$dc_edate = date('Y-m-d', strtotime($dc_sdate . ' +' . ($dc_days - 1) . ' day'));
$dc_kind  = isset($_GET['kind']) ? $_GET['kind'] : '';          // '' 전체 / tour 투어만 / transfer 공항만
$dc_issue = isset($_GET['issue']) ? $_GET['issue'] : '';        // 1 = 미비 행사만
$dc_menu  = "division=" . urlencode($division) . "&pdx=" . urlencode($pdx) . "&sub=" . urlencode($sub);

/* ============ 메일 미리보기 ============ */
$dc_preview = isset($_GET['preview']) ? $_GET['preview'] : '';
if ($dc_preview === 'customer' || $dc_preview === 'guide') {
	$pv_date = (isset($_GET['pdate']) && dn_valid_date($_GET['pdate'])) ? $_GET['pdate'] : '';
	$pv_list = array();
	if ($pv_date !== '') {
		if ($dc_preview === 'customer') {
			foreach (dn_customer_groups(dn_customer_targets($pv_date)) as $g) {
				if (isset($_GET['pcode']) && $_GET['pcode'] !== '') {
					$has = false;
					foreach ($g['items'] as $x) if ($x['p_code'] === $_GET['pcode']) $has = true;
					if (!$has) continue;
				}
				$pv_list[] = array('to' => $g['email'] !== '' ? $g['email'] : '(이메일 없음)', 'mail' => dn_customer_mail($g));
			}
		} else {
			foreach (dn_guide_targets($pv_date) as $g) {
				if (isset($_GET['pcode']) && $_GET['pcode'] !== '') {
					$has = false;
					foreach ($g['tours'] as $x) if ($x['p_code'] === $_GET['pcode']) $has = true;
					if (!$has) continue;
				}
				$pv_list[] = array('to' => $g['email'] !== '' ? $g['email'] : '(이메일 없음 - 가이드 등록화면 이메일 입력 필요)', 'mail' => dn_guide_mail($g));
			}
		}
	}
?>
<div id="contentwrapper">
	<div class="main_content">
		<div id="jCrumbs" class="breadCrumb module">
			<ul>
				<li><a href="/admin"><i class="glyphicon glyphicon-home"></i></a></li>
				<li><a href="depart_checklist.php?<?=$dc_menu?>&sdate=<?=dn_esc($dc_sdate)?>&days=<?=$dc_days?>">출발 전 체크리스트</a></li>
				<li><?=$dc_preview === 'customer' ? '고객 출발안내' : '가이드 일정'?> 메일 미리보기 (<?=dn_esc($pv_date)?>)</li>
			</ul>
		</div>
		<p class="text-muted">자동발송 시 실제로 나가는 본문입니다. 이 화면에서는 발송되지 않습니다. (<?=count($pv_list)?>통)</p>
		<?php foreach ($pv_list as $pv) { ?>
		<div class="panel panel-default">
			<div class="panel-heading"><b>받는사람</b> <?=dn_esc($pv['to'])?> &nbsp; <b>제목</b> <?=dn_esc($pv['mail']['subject'])?></div>
			<div class="panel-body"><?=$pv['mail']['html']?></div>
		</div>
		<?php } ?>
		<?php if (!$pv_list) { ?><div class="alert alert-info">대상이 없습니다.</div><?php } ?>
	</div>
</div>
<?php include "include/side_m.php"; ?>
</body>
</html>
<?php
	exit;
}

/* ============ 체크리스트 ============ */
$dc_rows = dn_checklist($dc_sdate, $dc_edate);
$dc_sent = dn_sent_map();

// 고객메일 발송현황: 행사별 (대상 = 확정 로컬상품 예약)
$dc_cust_stat = array();
foreach ($dc_sent as $type => $recs) {
	if ($type !== 'customer') continue;
	foreach ($recs as $key => $rec) {
		$p = explode('|', $key);
		if (count($p) !== 3) continue;
		$k = $p[2] . '|' . $p[1];
		if (!isset($dc_cust_stat[$k])) $dc_cust_stat[$k] = array('sent' => 0, 'fail' => 0, 'skip' => 0);
		if (isset($dc_cust_stat[$k][$rec['status']])) $dc_cust_stat[$k][$rec['status']]++;
	}
}

$dc_total = 0; $dc_bad = 0;
$dc_list = array();
foreach ($dc_rows as $r) {
	if ($dc_kind === 'tour' && $r['transfer']) continue;
	if ($dc_kind === 'transfer' && !$r['transfer']) continue;

	$issues = array();
	$unassigned = $r['pax'] - $r['car_pax'];
	if ($unassigned > 0) $issues[] = 'car';
	if ($r['stale_car'] > 0) $issues[] = 'stale';
	$noGuide = 0;
	foreach ($r['buses'] as $b) if ($b['guide'] === '') $noGuide++;
	if (!$r['buses'] || $noGuide > 0) $issues[] = 'guide';
	if ($r['p_type'] == '1' && !$r['transfer'] && $r['no_meet'] > 0) $issues[] = 'meet';

	$r['unassigned'] = $unassigned;
	$r['no_guide']   = $noGuide;
	$r['issues']     = $issues;

	$dc_total++;
	if ($issues) $dc_bad++;
	if ($dc_issue === '1' && !$issues) continue;
	$dc_list[] = $r;
}

$dc_today = date('Y-m-d');
function dc_ok($txt) { return "<span class='label label-success'>" . $txt . "</span>"; }
function dc_ng($txt) { return "<span class='label label-danger'>" . $txt . "</span>"; }
function dc_warn($txt) { return "<span class='label label-warning'>" . $txt . "</span>"; }
function dc_na($txt = '-') { return "<span class='text-muted'>" . $txt . "</span>"; }
?>
<style>
	.dc-table th, .dc-table td { vertical-align: middle !important; }
	.dc-table tr.dc-bad > td:first-child { border-left: 4px solid #d9534f; }
	.dc-table .label { display: inline-block; margin: 1px 0; font-size: 90%; }
	.dc-summary .well { margin-bottom: 10px; padding: 10px 15px; }
	.dc-summary .num { font-size: 22px; font-weight: bold; }
	.dc-links a { margin: 1px 0; }
</style>
<div id="contentwrapper" class="reservationDetailForm">
	<div class="main_content">
		<div id="jCrumbs" class="breadCrumb module">
			<ul>
				<li><a href="/admin"><i class="glyphicon glyphicon-home"></i></a></li>
				<li><a href="#">행사관리</a></li>
				<li>출발 전 체크리스트</li>
			</ul>
		</div>

		<form method="get" action="depart_checklist.php" class="form-inline" style="margin-bottom:12px;">
			<input type="hidden" name="division" value="<?=dn_esc($division)?>">
			<input type="hidden" name="pdx" value="<?=dn_esc($pdx)?>">
			<input type="hidden" name="sub" value="<?=dn_esc($sub)?>">
			<div class="input-group input-group-sm" style="width:160px;">
				<input type="text" name="sdate" data-date-format="yyyy-mm-dd" class="form-control js-dateInput" autocomplete="off" value="<?=dn_esc($dc_sdate)?>">
				<span class="input-group-btn"><button class="btn btn-default js-dateInputBtn" type="button"><span class="glyphicon glyphicon-calendar"></span></button></span>
			</div>
			부터
			<select name="days" class="form-control input-sm">
				<?php foreach (array(1, 2, 3, 5, 7, 14) as $d) { ?>
				<option value="<?=$d?>" <?=$dc_days == $d ? 'selected' : ''?>><?=$d?>일간</option>
				<?php } ?>
			</select>
			<select name="kind" class="form-control input-sm">
				<option value="">전체</option>
				<option value="tour" <?=$dc_kind === 'tour' ? 'selected' : ''?>>투어만</option>
				<option value="transfer" <?=$dc_kind === 'transfer' ? 'selected' : ''?>>공항픽업/샌딩만</option>
			</select>
			<label class="checkbox-inline"><input type="checkbox" name="issue" value="1" <?=$dc_issue === '1' ? 'checked' : ''?>> 미비 행사만</label>
			<button type="submit" class="btn btn-primary btn-sm">조회</button>
			<span class="text-muted" style="margin-left:10px;"><?=dn_esc($dc_sdate)?> ~ <?=dn_esc($dc_edate)?></span>
		</form>

		<div class="row dc-summary">
			<div class="col-sm-3"><div class="well">행사 <span class="num"><?=$dc_total?></span></div></div>
			<div class="col-sm-3"><div class="well">미비 행사 <span class="num text-danger"><?=$dc_bad?></span></div></div>
			<div class="col-sm-6"><div class="well" style="font-size:12px;">
				자동메일: 고객 출발안내 <b>D-2</b> (확정된 로컬상품 예약) · 가이드 일정 <b>D-1</b> (메인/서브 가이드)<br>
				미리보기:
				<a href="depart_checklist.php?<?=$dc_menu?>&preview=customer&pdate=<?=date('Y-m-d', strtotime($dc_today . ' +2 day'))?>" target="_blank">고객 (<?=date('m-d', strtotime($dc_today . ' +2 day'))?> 출발)</a> ·
				<a href="depart_checklist.php?<?=$dc_menu?>&preview=guide&pdate=<?=date('Y-m-d', strtotime($dc_today . ' +1 day'))?>" target="_blank">가이드 (<?=date('m-d', strtotime($dc_today . ' +1 day'))?> 출발)</a>
			</div></div>
		</div>

		<table class="table table-bordered table-condensed table-hover dc-table">
			<thead>
				<tr class="active">
					<th class="text-center">출발일<h6>Date</h6></th>
					<th>상품<h6>Product</h6></th>
					<th class="text-center">예약 / 인원<h6>Bookings / Pax</h6></th>
					<th class="text-center">차량배정<h6>Vehicle</h6></th>
					<th>가이드<h6>Guide</h6></th>
					<th class="text-center">미팅장소<h6>Meeting</h6></th>
					<th class="text-center">고객안내메일<h6>Customer Mail</h6></th>
					<th class="text-center">가이드메일<h6>Guide Mail</h6></th>
					<th class="text-center">바로가기<h6>Go</h6></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ($dc_list as $r) {
				$qs = $dc_menu . "&st=" . urlencode($r['stDate']) . "&pcode=" . urlencode($r['p_code']);
				$dday = (int)round((strtotime($r['stDate']) - strtotime($dc_today)) / 86400);
				$k = $r['stDate'] . '|' . $r['p_code'];
				$isLocal = ($r['p_type'] == '1' && !$r['transfer']);
			?>
				<tr class="<?=$r['issues'] ? 'dc-bad' : ''?>">
					<td class="text-center" nowrap>
						<?=dn_esc(substr($r['stDate'], 5))?><br>
						<small class="<?=$dday <= 1 ? 'text-danger' : 'text-muted'?>"><?=$dday == 0 ? '오늘' : ($dday > 0 ? 'D-' . $dday : 'D+' . abs($dday))?></small>
					</td>
					<td>
						<?=dn_esc($r['p_name'] !== '' ? $r['p_name'] : $r['p_code'])?><br>
						<small class="text-muted"><?=dn_esc($r['p_code'])?><?=$r['transfer'] ? ' · 공항' : ($r['p_type'] == '1' ? ' · 로컬' : ($r['p_type'] == '2' ? ' · 인바운드' : ''))?></small>
					</td>
					<td class="text-center"><?=$r['rev_cnt']?>건 / <?=$r['pax']?>명</td>
					<td class="text-center">
						<?php
						if ($r['unassigned'] > 0) echo dc_ng('미배정 ' . $r['unassigned'] . '명');
						else echo dc_ok($r['car_pax'] . '명 배정');
						if ($r['stale_car'] > 0) echo '<br>' . dc_warn('취소예약 잔존 ' . $r['stale_car'] . '명');
						?>
					</td>
					<td>
						<?php
						if (!$r['buses']) {
							echo dc_ng('차량배정 후 가이드배정');
						} else {
							foreach ($r['buses'] as $b) {
								echo dn_esc($b['bus_num']) . '호차 ';
								echo $b['guide'] !== '' ? dc_ok(dn_esc($b['guide'])) : dc_ng('미배정');
								echo ' <small class="text-muted">' . $b['pax'] . '명</small><br>';
							}
						}
						?>
					</td>
					<td class="text-center">
						<?php
						if (!$isLocal) echo dc_na();
						else if ($r['no_meet'] > 0) echo dc_warn('미입력 ' . $r['no_meet'] . '건');
						else echo dc_ok('입력완료');
						?>
					</td>
					<td class="text-center">
						<?php
						if (!$isLocal) {
							echo dc_na();
						} else {
							$cs = isset($dc_cust_stat[$k]) ? $dc_cust_stat[$k] : array('sent' => 0, 'fail' => 0, 'skip' => 0);
							if ($cs['sent'] > 0) echo dc_ok('발송 ' . $cs['sent'] . '/' . $r['done_cnt']);
							if ($cs['fail'] > 0) echo ' ' . dc_ng('실패 ' . $cs['fail']);
							if ($cs['skip'] > 0) echo ' ' . dc_warn('이메일없음 ' . $cs['skip']);
							if ($cs['sent'] + $cs['fail'] + $cs['skip'] == 0) {
								echo $dday > 2 ? dc_na(date('m-d', strtotime($r['stDate'] . ' -2 day')) . ' 발송예정') : dc_na('기록없음');
							}
							echo "<br><a href='depart_checklist.php?{$dc_menu}&preview=customer&pdate=" . urlencode($r['stDate']) . "&pcode=" . urlencode($r['p_code']) . "' target='_blank'><small>미리보기</small></a>";
						}
						?>
					</td>
					<td class="text-center">
						<?php
						if (!$r['guides']) {
							echo dc_na();
						} else {
							$gs = 0; $gf = 0; $gtot = count($r['guides']);
							foreach ($r['guides'] as $gid => $one) {
								$gk = dn_guide_key($gid, $r['stDate']);
								if (isset($dc_sent['guide'][$gk])) {
									if ($dc_sent['guide'][$gk]['status'] === 'sent') $gs++; else $gf++;
								}
							}
							if ($gs > 0) echo dc_ok('발송 ' . $gs . '/' . $gtot);
							if ($gf > 0) echo ' ' . dc_ng('실패/이메일없음 ' . $gf);
							if ($gs + $gf == 0) echo $dday > 1 ? dc_na(date('m-d', strtotime($r['stDate'] . ' -1 day')) . ' 발송예정') : dc_na('기록없음');
							echo "<br><a href='depart_checklist.php?{$dc_menu}&preview=guide&pdate=" . urlencode($r['stDate']) . "&pcode=" . urlencode($r['p_code']) . "' target='_blank'><small>미리보기</small></a>";
						}
						?>
					</td>
					<td class="text-center dc-links" nowrap>
						<?php if (!$r['transfer']) { ?>
						<a class="btn btn-default btn-xs" href="car_assign_m.php?<?=$qs?>" target="_blank">차량</a>
						<?php } ?>
						<a class="btn btn-default btn-xs" href="guide_assign_m.php?<?=$qs?>" target="_blank">가이드</a>
						<a class="btn btn-default btn-xs" href="event_reservation_detail.php?<?=$qs?>" target="_blank">예약자</a>
					</td>
				</tr>
			<?php } ?>
			<?php if (!$dc_list) { ?>
				<tr><td colspan="9" class="text-center text-muted" style="padding:30px;">조회된 행사가 없습니다.</td></tr>
			<?php } ?>
			</tbody>
		</table>
	</div>
</div>

<?php include "include/side_m.php"; ?>
</body>
</html>
