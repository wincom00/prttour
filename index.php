<?php
    include "include/header.php";
	//include "include/inc_base.php";
	if ($_COOKIE['MEMLOGIN_ADMIN_PURUN'] != "") {
	} else {
		
        echo "<meta http-equiv='refresh' content='0; url=./login.php'>";
		
		exit;
	}
	$mm = date("m");
	$ym = date("Y-m");
	$ymd = date("Y-m-d");
	$qry00 = "select sum(p_cnt) cnt from reserve_info where revDate = '$ymd' && parent='MAIN' && rev_status !='CANCEL' ";
    $rst00 = mysql_query($qry00,$dbConn);
	$row00 = mysql_Fetch_assoc($rst00);

	$qry11 = "select count(*) cnt from reserve_info where substr(revDate,1,7) ='$ym'&& parent='MAIN' && rev_status !='CANCEL'";;
    $rst11 = mysql_query($qry11,$dbConn);
	$row11 = mysql_Fetch_assoc($rst11);


	$qry2 = "select count(*) cnt from reserve_info where substr(revDate,1,7) ='$ym'&& parent='MAIN' && rev_status !='CANCEL'";
    $rst2 = mysql_query($qry2,$dbConn);
	$row2 = mysql_Fetch_assoc($rst2);

	

	$qry5 = "select count(*) cnt from reserve_info where YEARWEEK(revDate) = YEARWEEK(now()) && parent='MAIN' && rev_status !='CANCEL' ";
    $rst5 = mysql_query($qry5,$dbConn);
	$row5 = mysql_Fetch_assoc($rst5);

	$qry6 = "select sum(p_cnt) cnt from reserve_info where substr(revDate,1,7) ='$ym' && parent='MAIN' && rev_status !='CANCEL' ";
    $rst6 = mysql_query($qry6,$dbConn);
	$row6 = mysql_Fetch_assoc($rst6);

	$qry7 = "select sum(p_cnt) cnt from reserve_info where YEARWEEK(revDate) = YEARWEEK(now()) && parent='MAIN' && rev_status !='CANCEL' ";
    $rst7 = mysql_query($qry7,$dbConn);
	$row7 = mysql_Fetch_assoc($rst7);

	// 일간 예약건수 (Daily Sale 예약건수 — 기존엔 월간 $row11을 표시하고 있었음)
	$qry_dcnt = "select count(*) cnt from reserve_info where revDate = '$ymd' && parent='MAIN' && rev_status !='CANCEL' ";
    $rst_dcnt = mysql_query($qry_dcnt,$dbConn);
	$row_dcnt = mysql_Fetch_assoc($rst_dcnt);

	// 이번 달 일별 예약건수·인원 (예약현황 차트용 — 월간 $qry2 / $qry6 과 같은 조건이라 합계가 Monthly 행과 일치)
	$qry_daily = "select substr(revDate,1,10) d, count(*) cnt, sum(p_cnt) pax from reserve_info where substr(revDate,1,7) ='$ym' && parent='MAIN' && rev_status !='CANCEL' group by d";
    $rst_daily = mysql_query($qry_daily,$dbConn);
	$sale_daily = array();
	for ($i = 1; $i <= (int)date('j'); $i++) { $sale_daily[$ym.'-'.sprintf('%02d', $i)] = array('cnt'=>0, 'pax'=>0); }
	while ($r = mysql_fetch_assoc($rst_daily)) {
		$sale_daily[$r['d']] = array('cnt'=>(int)$r['cnt'], 'pax'=>(int)$r['pax']);
	}
	ksort($sale_daily);
	$sale_days = array(); $sale_cnt = array(); $sale_pax = array();
	foreach ($sale_daily as $sd => $sv) { $sale_days[] = (int)substr($sd, 8, 2); $sale_cnt[] = $sv['cnt']; $sale_pax[] = $sv['pax']; }

	function printBoard($table_id){
		
		global $dbConn,$division,$pdx,$sub;

		$qry1 = "select * from paran_board where tablename = '$table_id' order by seq_no desc limit 10";
		$rst1 = mysql_query($qry1,$dbConn);


		$num1 = 0;

		while($row1 = mysql_fetch_assoc($rst1)){
			if ($table_id == '25') {
				$url ='board_view.php?division=8&pdx=1&sub=25&table_id='.$table_id.'&';
			}
			if ($table_id == '15') {
				$url ='board_view.php?division=8&pdx=1&sub=15&table_id='.$table_id.'&';
			}
			if ($table_id == '10') {
				$url ='board_view.php?division=8&pdx=1&sub=10&table_id='.$table_id.'&';
			} 
			if ($table_id == '01') {
				$url ='board_view.php?division=8&pdx=1&sub=10&table_id='.$table_id.'&';
			}
			if ($table_id == '35') {
				$url ='board_view.php?division=8&pdx=1&sub=35&table_id='.$table_id.'&';;
			}
			if ($table_id == '80') {
				$url ='board_view.php?division=8&pdx=1&sub=35&table_id='.$table_id.'&';;
			}
			$today = explode(" ",$row1['wdate']);
			$today2 = explode("-",$today[0]);

			$yesterday1 = date("Y-m-d H:i:s",time()-86400);
			if($row1['wdate'] > $yesterday1)
			{
			$new_icon = "<img src='img/New2.gif'>";
			}
			else
			{
			$new_icon = "&nbsp;";
			}

			$title = Misc::cutLongString($row1['title'], 25, $dot=true);

			$content .= "<li class='board-item'>
						<a href=".$url."no={$row1['seq_no']}&start=0&board_mode=view>$title</a> $new_icon
						<span class='board-date'>$today2[1].$today2[2]</span>
					</li>
			";

			$num1++;

		}

		echo $content;
	}


	$ymdate = date("Y-m");
	$qrymem = "select userid,kor_name from  member_list where division='admin' && out_yn is null || out_yn='n";
	$qry100 ="SELECT a.base_rate, SUM(a.p_cnt) cnt,SUM(last_total) totamt,COUNT(a.reserveCode) pcnt ,b.kor_name,b.c_part1 FROM reserve_info a ,member_list b ,product_master c WHERE a.userid=b.userid  && a.p_code= c.p_code && c.p_type =5  && (a.rev_status ='DONE' ||a.rev_status ='ORDER') && a.parent='MAIN' && a.tour_type='3'
	&& DATE_FORMAT(a.stDate, '%Y-%m')= '$ymdate'  GROUP BY a.userid";
	$rst100 = mysql_query($qry100);
	//  echo $qry1
   
	while($row = mysql_fetch_assoc($rst100)) 
	{
			
			$events[] = [
			'label' =>$row['kor_name'],
			
			'y' => $row['pcnt']
		
			 ];
			


    }

	
	//$qry101 = "select userid,kor_name from  member_list where division='admin' && out_yn is null || out_yn='n";
	$qry101 ="SELECT a.base_rate, SUM(a.p_cnt) cnt,SUM(last_total) totamt,COUNT(a.reserveCode) pcnt ,b.kor_name,b.c_part1 FROM reserve_info a ,member_list b ,product_master c WHERE a.userid=b.userid  && a.p_code= c.p_code && c.p_type !=5  && (a.rev_status ='DONE' ||a.rev_status ='ORDER') && a.parent='MAIN' && a.tour_type='1'
	&& DATE_FORMAT(a.stDate, '%Y-%m')= '$ymdate'  GROUP BY a.userid";
	$rst101 = mysql_query($qry101);
	//  echo $qry101;

	while($row = mysql_fetch_assoc($rst101)) 
	{
			
			$events2[] = [
			'label' =>$row['kor_name'],
			'y' => $row['pcnt']
		
			 ];



    }

	// ===== 출발임박 미수금 요약 (인센티브 p_type=4 / 업체예약 tour_type=3 제외) =====
	$due_where = "
		    A.parent = 'MAIN'
		AND A.seq_no = (SELECT MIN(X.seq_no) FROM reserve_info X WHERE X.reserveCode = A.reserveCode AND X.parent = 'MAIN')
		AND IFNULL(A.rev_status,'') != 'CANCEL'
		AND IFNULL(A.last_bal,0) > 0
		AND IFNULL(A.tour_type,'') != '3'
		AND IFNULL(A.pricet,'')    != '3'
		AND IFNULL(P.p_type,0)     != 4
		AND A.stDate BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY ";

	$due_bucket_sql = "CASE WHEN A.stDate <= CURDATE() + INTERVAL  7 DAY  THEN 'd07'
	                        WHEN A.stDate <= CURDATE() + INTERVAL 14 DAY  THEN 'd14'
	                        ELSE 'd30' END";

	$due_sum = array(
		'd07' => array('cnt'=>0,'bal'=>0), 'd14' => array('cnt'=>0,'bal'=>0), 'd30' => array('cnt'=>0,'bal'=>0),
	);
	$due_tot_cnt = 0; $due_tot_bal = 0;

	$qry_due = "SELECT {$due_bucket_sql} AS bk, COUNT(*) AS cnt, SUM(IFNULL(A.last_bal,0)) AS bal
	            FROM reserve_info A LEFT JOIN product_master P ON P.p_code = A.p_code
	            WHERE {$due_where} GROUP BY bk";
	$rst_due = mysql_query($qry_due, $dbConn);
	while ($r = mysql_fetch_assoc($rst_due)) {
		$due_sum[$r['bk']] = array('cnt'=>(int)$r['cnt'], 'bal'=>(float)$r['bal']);
		$due_tot_cnt += (int)$r['cnt'];
		$due_tot_bal += (float)$r['bal'];
	}

	$qry_duelist = "SELECT A.reserveCode, A.stDate, A.p_name, A.book_pri, A.tour_type,
	                       A.last_total, A.last_bal, A.payment_st,
	                       DATEDIFF(A.stDate, CURDATE()) AS dday,
	                       {$due_bucket_sql} AS bk
	                FROM reserve_info A LEFT JOIN product_master P ON P.p_code = A.p_code
	                WHERE {$due_where}
	                ORDER BY A.stDate ASC, A.last_bal DESC LIMIT 300";
	$rst_duelist = mysql_query($qry_duelist, $dbConn);

	// 구간별로 나눠서 담는다
	$due_rows = array('d07'=>array(), 'd14'=>array(), 'd30'=>array());
	while ($r = mysql_fetch_assoc($rst_duelist)) {
		$due_rows[$r['bk']][] = $r;
	}

	$due_tabs = array(
		'd07'  => array('label'=>'출발 7일 이내',   'cls'=>'is-warn'),
		'd14'  => array('label'=>'출발 8~14일',     'cls'=>'is-soon'),
		'd30'  => array('label'=>'출발 15~30일',    'cls'=>'is-far'),
	);

	// 결제상태 코드 → 한글 (account_pay_list.php / base_reservation_m.php 표기와 동일)
	$pay_kor = array('READY'=>'미납', 'PPAY'=>'부분완납', 'DONE'=>'완납', 'OPAY'=>'환불', 'GPAY'=>'단체결제', 'CGPAY'=>'단체결제');

	// 기본 선택 = 건수가 있는 첫 구간
	$due_active = 'd07';
	foreach ($due_tabs as $k => $v) {
		if ($due_sum[$k]['cnt'] > 0) { $due_active = $k; break; }
	}
?>

	<link href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/static/pretendard-dynamic-subset.min.css" rel="stylesheet">
    <style>
		/* ===== 대시보드 — 문서형 시트 스타일 (기준: invoice_page.php, 서체는 Pretendard 단일) ===== */
		#contentwrapper.dash-page .main_content {background:#eceef1;}
		.dash {font-family:'Pretendard',-apple-system,BlinkMacSystemFont,'Malgun Gothic',sans-serif;font-size:14px;color:#2b3138;-webkit-font-smoothing:antialiased;}
		.dash a {color:#2b5d8c;}
		.dash a:hover {color:#234c73;}
		.dash .num {font-family:inherit;font-variant-numeric:tabular-nums;white-space:nowrap;}

		/* 시트 */
		.dash .sheet {background:#fff;border:1px solid #d7dbe0;box-shadow:0 1px 4px rgba(30,40,55,.07);padding:24px 30px 28px;margin:0 0 18px;}

		/* 섹션 헤더 */
		.dash .book_header {display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:4px 16px;
		                    font-size:16px;font-weight:800;color:#22303e;line-height:1.5;
		                    padding:2px 0 8px 10px;margin:0 0 14px;border-left:3px solid #2b5d8c;border-bottom:1px solid #e3e7ec;}
		.dash .book_header .head-aside {font-size:13px;font-weight:400;color:#45505c;}
		.dash .book_header .head-aside b {font-size:16px;font-weight:700;color:#22303e;}
		.dash .sheet-note {font-size:13px;color:#8b95a1;margin:-6px 0 14px;}

		/* 버튼 */
		.dash .btn-tool {display:inline-block;font-family:inherit;font-size:13px;font-weight:700;color:#3a4450;background:#fff;
		                 border:1px solid #b9c0c9;border-radius:2px;padding:7px 18px;cursor:pointer;transition:background .15s,border-color .15s;}
		.dash .btn-tool:hover {background:#f2f4f7;border-color:#8d97a3;color:#22303e;text-decoration:none;}
		.dash .btn-tool.primary {color:#fff;background:#2b5d8c;border-color:#2b5d8c;}
		.dash .btn-tool.primary:hover {background:#234c73;border-color:#234c73;color:#fff;}
		.dash a:focus-visible, .dash button:focus-visible {outline:2px solid #2b5d8c;outline-offset:2px;}

		/* 바로가기 */
		.dash .sheet-quick {display:flex;align-items:center;flex-wrap:wrap;gap:12px 24px;padding:16px 30px;}
		.dash .sheet-quick .book_header {border-bottom:0;margin:0;padding:1px 0 1px 10px;}
		.dash .quick-links {display:flex;flex-wrap:wrap;gap:8px;}

		/* 공통 테이블 */
		.dash table.tbl {width:100%;border-collapse:collapse;font-size:14px;line-height:1.6;margin:0;
		                 border-top:2px solid #3a4a5c;border-bottom:1px solid #c9cfd6;}
		.dash table.tbl th, .dash table.tbl td {border:1px solid #e2e6ea;border-left:none;border-right:none;padding:8px 12px;vertical-align:middle;}
		.dash table.tbl thead th {background:#f6f8fa;color:#45505c;font-weight:700;text-align:center;white-space:nowrap;
		                          border-bottom:1px solid #c9cfd6;padding:9px 10px 7px;}
		.dash table.tbl thead th h6 {margin:1px 0 0;font-size:11px;font-weight:400;color:#8b95a1;letter-spacing:.5px;text-transform:uppercase;line-height:1.2;}
		.dash table.tbl .cell-label {background:#f6f8fa;color:#45505c;font-weight:700;text-align:center;white-space:nowrap;width:16%;border-right:1px solid #e2e6ea;}
		.dash table.tbl .cell-c {text-align:center;}
		.dash table.tbl .amount {text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap;}

		/* 출발임박 미수금 — 구간 선택 */
		.dash .due-grid {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));background:#f6f8fa;
		                 border-top:2px solid #3a4a5c;border-bottom:1px solid #c9cfd6;}
		.dash .due-card {display:block;width:100%;margin:0;text-align:left;font:inherit;color:inherit;background:transparent;
		                 border:0;border-left:1px solid #e2e6ea;border-radius:0;padding:12px 18px 13px;cursor:pointer;}
		.dash .due-card:first-child {border-left:0;}
		.dash .due-card:hover {background:#eef1f4;}
		.dash .due-card.is-active {background:#fff;box-shadow:inset 0 3px 0 #2b5d8c;}
		.dash .due-card:focus-visible {outline-offset:-2px;}
		.dash .due-label {display:block;font-size:13px;font-weight:700;color:#45505c;}
		.dash .due-card.is-active .due-label {color:#2b5d8c;}
		.dash .due-amt {display:block;margin:3px 0 1px;font-variant-numeric:tabular-nums;
		                font-size:19px;font-weight:700;color:#22303e;white-space:nowrap;}
		.dash .due-card.is-zero .due-amt {color:#8b95a1;}
		.dash .due-cnt {display:block;font-size:13px;color:#8b95a1;}

		/* 출발임박 미수금 — 구간별 목록 */
		.dash .due-caption {display:flex;align-items:center;gap:8px;padding:18px 0 8px;font-size:14px;font-weight:800;color:#22303e;}
		.dash .due-caption-sum {margin-left:auto;font-size:13px;font-weight:400;color:#45505c;}
		.dash .due-dot {display:inline-block;width:8px;height:8px;background:#c9cfd6;}
		.dash .due-dot.is-warn {background:#2b5d8c;}
		.dash .due-scroll {max-height:420px;overflow:auto;border-top:2px solid #3a4a5c;border-bottom:1px solid #c9cfd6;}
		.dash .due-scroll table.tbl {border-top:0;border-bottom:0;min-width:860px;}
		.dash .due-scroll thead th {position:sticky;top:0;z-index:1;border-bottom:0;box-shadow:inset 0 -1px 0 #c9cfd6;}
		.dash .due-tbl td {font-size:13px;}
		.dash .due-tbl tbody tr:hover td {background:#f9fafb;}
		.dash .due-tbl .due-pname {max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
		.dash .due-tbl .due-bal {color:#b03030;font-weight:700;}
		.dash .due-tbl .label {display:inline-block;padding:1px 7px;border:1px solid #c9cfd6;border-radius:2px;background:#fff;
		                       color:#45505c;font-family:inherit;font-size:12px;font-weight:700;line-height:1.5;}
		.dash .due-dday {display:inline-block;min-width:56px;text-align:center;padding:1px 6px;border:1px solid #c9cfd6;border-radius:2px;
		                 background:#fff;color:#45505c;font-size:12px;font-weight:700;}
		.dash .due-dday.is-over {color:#b03030;border-color:#e3b9b9;background:#fbf4f4;}
		.dash .due-dday.is-warn {color:#2b5d8c;border-color:#b9cbe0;}
		.dash .due-empty {padding:26px 12px !important;text-align:center;color:#8b95a1;}

		/* 예약현황 — 기간별 표 + 일별 차트 2개 (예약건수·인원은 단위가 달라 한 축에 겹치지 않는다) */
		.dash .sale-grid {display:grid;grid-template-columns:minmax(260px,.8fr) 1fr 1fr;gap:24px 28px;align-items:start;}
		.dash .sale-head {font-size:14px;font-weight:800;color:#22303e;padding:0 0 7px;border-bottom:2px solid #3a4a5c;}
		.dash .sale-head span {font-weight:400;font-size:12px;color:#8b95a1;margin-left:4px;}
		.dash .sale-box table.tbl {border-top:0;}
		.dash .sale-box table.tbl .cell-label {width:auto;}
		.dash .sale-chart {margin:0;min-width:0;}
		.dash .sale-plot {height:220px;}
		.dash .sale-detail {margin-top:16px;}
		.dash .sale-detail summary {display:list-item;width:max-content;cursor:pointer;font-size:13px;font-weight:700;color:#45505c;}
		.dash .sale-detail summary:hover {color:#2b5d8c;}
		.dash .sale-detail-body {max-width:480px;max-height:360px;overflow:auto;margin-top:10px;}

		/* 게시판 */
		.dash .board-grid {display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0 28px;}
		.dash .board-head {display:flex;align-items:baseline;justify-content:space-between;padding:0 0 7px;border-bottom:2px solid #3a4a5c;}
		.dash .board-head strong {font-size:14px;font-weight:800;color:#22303e;}
		.dash .board-head a {font-size:12px;font-weight:700;color:#45505c;}
		.dash .board-head a:hover {color:#2b5d8c;}
		.dash .board-list {list-style:none;margin:0;padding:0;}
		.dash .board-item {display:flex;align-items:center;gap:6px;padding:7px 0;border-bottom:1px solid #e2e6ea;line-height:1.5;}
		.dash .board-item a {min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#2b3138;font-weight:400;}
		.dash .board-item a:hover {color:#2b5d8c;text-decoration:underline;}
		.dash .board-item img {flex:none;}
		.dash .board-date {flex:none;margin-left:auto;font-size:12px;color:#8b95a1;}

		@media (max-width:1199px) {
			.dash .board-grid {grid-template-columns:repeat(2,minmax(0,1fr));gap:24px 28px;}
			.dash .sale-grid {grid-template-columns:repeat(2,minmax(0,1fr));}
			.dash .sale-grid .sale-box {grid-column:1 / -1;}
		}
		@media (max-width:767px) {
			.dash .sheet {padding:18px 16px 20px;}
			.dash .sheet-quick {padding:14px 16px;}
			.dash .due-grid {grid-template-columns:1fr;}
			.dash .due-card {border-left:0;}
			.dash .due-card + .due-card {border-top:1px solid #e2e6ea;}
			.dash .board-grid {grid-template-columns:1fr;}
			.dash .sale-grid {grid-template-columns:1fr;}
		}
		@media (prefers-reduced-motion:reduce) {
			.dash * {transition:none !important;}
		}
	</style>

<div id="contentwrapper" class="js-mainPage dash-page">
	<div class="main_content dash">
	   <div id="jCrumbs" class="breadCrumb module">
			<ul>
				<li>
					<a href="#"><i class="glyphicon glyphicon-home"></i></a>
				</li>
			</ul>
	   </div>

		<!-- 바로가기 -->
		<section class="sheet sheet-quick">
			<h4 class="book_header">바로가기</h4>
			<div class="quick-links">
				<a class="btn-tool primary" href="base_reservation.php?division=3&pdx=2&sub=10&ty=1">예약등록</a>
				<a class="btn-tool" href="base_reservation_mylist.php?division=3&pdx=4&sub=10">MY 예약현황</a>
				<a class="btn-tool" href="employee_cal_mylist.php?division=6&pdx=3&sub=15">MY 수금현황</a>
			</div>
		</section>

		<!-- 출발임박 미수금 -->
		<section class="sheet">
			<h4 class="book_header">
				<span>출발임박 미수금</span>
				<span class="head-aside">합계 <b><?=number_format($due_tot_bal,2)?></b> / <?=number_format($due_tot_cnt)?>건</span>
			</h4>
			<div class="sheet-note">출발일 기준 오늘 ~ 향후 30일 · 인센티브 / 업체예약 제외</div>

			<div class="due-grid">
			<?php foreach ($due_tabs as $bk => $tab) { ?>
				<button type="button" class="due-card <?=$tab['cls']?><?=($bk == $due_active ? ' is-active' : '')?><?=($due_sum[$bk]['bal'] > 0 ? '' : ' is-zero')?>" data-bk="<?=$bk?>">
					<span class="due-label"><?=$tab['label']?></span>
					<span class="due-amt"><?=number_format($due_sum[$bk]['bal'],2)?></span>
					<span class="due-cnt"><?=number_format($due_sum[$bk]['cnt'])?>건</span>
				</button>
			<?php } ?>
			</div>

		<?php foreach ($due_tabs as $bk => $tab) { ?>
			<div class="due-panel js-duePanel" data-bk="<?=$bk?>" <?=($bk == $due_active ? '' : 'style="display:none;"')?>>
				<div class="due-caption">
					<span class="due-dot <?=$tab['cls']?>"></span><?=$tab['label']?>
					<span class="due-caption-sum"><?=number_format($due_sum[$bk]['cnt'])?>건 · <?=number_format($due_sum[$bk]['bal'],2)?></span>
				</div>
				<div class="due-scroll">
					<table class="tbl due-tbl">
						<thead>
							<tr>
								<th style="width:80px;">D-DAY</th>
								<th style="width:110px;">출발일<h6>Departure</h6></th>
								<th style="width:160px;">예약코드<h6>Booking No.</h6></th>
								<th>상품명<h6>Product</h6></th>
								<th style="width:100px;">예약자<h6>Booker</h6></th>
								<th style="width:120px;">총액<h6>Total</h6></th>
								<th style="width:120px;">미수금<h6>Balance</h6></th>
								<th style="width:90px;">결제<h6>Payment</h6></th>
							</tr>
						</thead>
						<tbody>
						<?php
							foreach ($due_rows[$bk] as $d) {
								$dday = (int)$d['dday'];
								if ($dday < 0)      { $dcls = 'is-over'; $dtxt = 'D+'.abs($dday); }
								else if ($dday == 0){ $dcls = 'is-over'; $dtxt = 'D-DAY'; }
								else if ($dday <= 7){ $dcls = 'is-warn'; $dtxt = 'D-'.$dday; }
								else                { $dcls = '';        $dtxt = 'D-'.$dday; }

								$dsub  = ($d['tour_type'] == '2') ? '20' : '15';
								$durl  = "base_reservation_m.php?division=3&pdx=2&sub={$dsub}&pricet=".urlencode($d['tour_type'])
								       . "&estimateCode=".urlencode($d['reserveCode']);
								$dname = Misc::cutLongString(strip_tags($d['p_name']), 40, $dot=true);
						?>
							<tr>
								<td class="cell-c"><span class="due-dday <?=$dcls?>"><?=$dtxt?></span></td>
								<td class="cell-c num"><?=htmlspecialchars($d['stDate'])?></td>
								<td class="num"><a href="<?=$durl?>" target="_blank"><?=htmlspecialchars($d['reserveCode'])?></a></td>
								<td class="due-pname" title="<?=htmlspecialchars(strip_tags($d['p_name']))?>"><?=$dname?></td>
								<td><?=htmlspecialchars($d['book_pri'])?></td>
								<td class="amount"><?=number_format((float)$d['last_total'],2)?></td>
								<td class="amount due-bal"><?=number_format((float)$d['last_bal'],2)?></td>
								<td class="cell-c"><span class="label label-default" title="<?=htmlspecialchars($d['payment_st'])?>"><?=htmlspecialchars(isset($pay_kor[$d['payment_st']]) ? $pay_kor[$d['payment_st']] : $d['payment_st'])?></span></td>
							</tr>
						<?php } if (count($due_rows[$bk]) == 0) { ?>
							<tr><td colspan="8" class="due-empty">해당 구간의 미수금 건이 없습니다.</td></tr>
						<?php } ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php } ?>
		</section>

        <!-- 예약현황 -->
		<section class="sheet">
			<h4 class="book_header">예약현황</h4>
			<div class="sale-grid">
				<div class="sale-box">
					<div class="sale-head">기간별 합계</div>
					<table class="tbl sale-tbl">
						<thead>
							<tr>
								<th class="cell-label">구분<h6>Period</h6></th>
								<th>예약건수<h6>Bookings</h6></th>
								<th>인원<h6>Pax</h6></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td class="cell-label">Daily Sale</td>
								<td class="amount"><?php echo $row_dcnt['cnt'];?></td>
								<td class="amount"><?php echo $row00['cnt'];?></td>
							</tr>
							<tr>
								<td class="cell-label">Monthly Sale</td>
								<td class="amount"><?php echo $row2['cnt'];?></td>
								<td class="amount"><?php echo $row6['cnt'];?></td>
							</tr>
							<tr>
								<td class="cell-label">Weekly Sale</td>
								<td class="amount"><?php echo $row5['cnt'];?></td>
								<td class="amount"><?php echo $row7['cnt'];?></td>
							</tr>
						</tbody>
					</table>
				</div>
				<figure class="sale-chart">
					<figcaption class="sale-head">이번 달 일별 예약건수<span>건</span></figcaption>
					<div id="chartSaleCnt" class="sale-plot"></div>
				</figure>
				<figure class="sale-chart">
					<figcaption class="sale-head">이번 달 일별 인원<span>명</span></figcaption>
					<div id="chartSalePax" class="sale-plot"></div>
				</figure>
			</div>
			<details class="sale-detail">
				<summary>일별 표 보기</summary>
				<div class="sale-detail-body">
					<table class="tbl">
						<thead>
							<tr>
								<th>일자<h6>Date</h6></th>
								<th>예약건수<h6>Bookings</h6></th>
								<th>인원<h6>Pax</h6></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ($sale_daily as $sd => $sv) { ?>
							<tr>
								<td class="cell-c num"><?=$sd?></td>
								<td class="amount"><?=$sv['cnt']?></td>
								<td class="amount"><?=$sv['pax']?></td>
							</tr>
						<?php } ?>
						</tbody>
					</table>
				</div>
			</details>
				<!--<div class="col-sm-12 tac index_margin-top">
					<table class="table table-borderless index_margin-bottom">
						<tr>
							<td width="100%" style="padding-top:10px;">
							    <!-- 예약현황 - bar chart
								<div id="bar-container" style="min-width: 310px; height: 270px; max-width: 600px; margin: 0 auto"></div>
							</td>
						</tr>

					</table>
				</div>
			</div>-->
			<!-- 예약현황 - pie chart
			<div class="col-sm-4">
				<div id="pie-container" style="min-width: 310px; height: 250px; max-width: 600px; margin: 0 auto"></div>
			</div>-->
		</section>
    <!--    <div class="col-sm-12">git
		  <div class="col-sm-4">
					<div id="chartContainer" style="height: 370px; width: 100%;"></div>
		  </div>
		   <div class="col-sm-8">
					<div id="chartContainer2" style="height: 370px; width: 100%;"></div>
		  </div>
		<div>
		<!-- 게시판 -->
		<section class="sheet">
			<h4 class="book_header">게시판</h4>
			<div class="board-grid">
				<div class="board-col">
					<div class="board-head">
						<strong>단체문의</strong>
						<a href="board_list.php?division=8&pdx=3&sub=10&table_id=35">더보기</a>
					</div>
					<ul class="board-list"><?php printBoard('35'); ?></ul>
				</div>
				<div class="board-col">
					<div class="board-head">
						<strong>신상품게시판</strong>
						<a href="board_list.php?division=8&pdx=1&sub=28&table_id=80">더보기</a>
					</div>
					<ul class="board-list"><?php printBoard('80'); ?></ul>
				</div>
				<div class="board-col">
					<div class="board-head">
						<strong>사내공지</strong>
						<a href="board_list.php?division=8&pdx=1&sub=15&table_id=15">더보기</a>
					</div>
					<ul class="board-list"><?php printBoard('15'); ?></ul>
				</div>
				<div class="board-col">
					<div class="board-head">
						<strong>문의게시판</strong>
						<a href="board_list.php?division=8&pdx=1&sub=10&table_id=01">더보기</a>
					</div>
					<ul class="board-list"><?php printBoard('01'); ?></ul>
				</div>
			</div>
		</section>
	</div>
</div>

	    <?php
			include "include/side_m.php"
		?>
		
	<script src="https://cdnjs.cloudflare.com/ajax/libs/canvasjs/1.7.0/canvasjs.min.js" integrity="sha512-FJ2OYvUIXUqCcPf1stu+oTBlhn54W0UisZB/TNrZaVMHHhYvLBV9jMbvJYtvDe5x/WVaoXZ6KB+Uqe5hT2vlyA==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/highcharts/11.4.3/highcharts.js" integrity="sha512-qCaTHDKX58QLNYgW+wHYhMDNak+/fN7qg1ZNMsbmDhyOnceqaOOtPCLIELLpdRdvIngZZPw1rmrtmc9EFfJLOQ==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

		<!-- 출발임박 미수금 구간 전환 -->
		<script>
		$(document).off('click.dueTab').on('click.dueTab', '.due-card', function () {
			var bk = $(this).data('bk');
			$('.due-card').removeClass('is-active');
			$(this).addClass('is-active');
			$('.js-duePanel').hide().filter('[data-bk="' + bk + '"]').show();
		});
		</script>

		<!-- 예약현황 일별 차트 (Highcharts — 단일 계열 2개, 축 1개씩) -->
		<script>
		$(function () {
			if (typeof Highcharts === 'undefined') { return; }
			var days = <?php echo json_encode($sale_days); ?>;
			var mon  = <?php echo (int)date('n'); ?>;

			function dailyChart(id, unit, data) {
				var max = Math.max.apply(null, data.concat([0])), labeled = false;
				Highcharts.chart(id, {
					chart: {type: 'column', height: 220, spacing: [14, 4, 4, 0], animation: false,
					        style: {fontFamily: "'Pretendard','Malgun Gothic',sans-serif"}},
					title: {text: null},
					credits: {enabled: false},
					legend: {enabled: false},
					xAxis: {categories: days, lineColor: '#c9cfd6', tickLength: 0,
					        labels: {autoRotation: false, step: Math.ceil(days.length / 10), style: {color: '#8b95a1', fontSize: '11px'}}},
					yAxis: {title: {text: null}, min: 0, allowDecimals: false, gridLineColor: '#eef1f4',
					        labels: {style: {color: '#8b95a1', fontSize: '11px'}}},
					tooltip: {backgroundColor: '#fff', borderColor: '#c9cfd6', borderRadius: 2, shadow: false, padding: 8,
					          headerFormat: '', style: {color: '#45505c', fontSize: '12px'},
					          pointFormatter: function () {
					              return '<b style="color:#22303e;font-size:13px">' + this.y + unit + '</b>  ' + mon + '월 ' + this.category + '일';
					          }},
					plotOptions: {column: {color: '#2b62a0', borderWidth: 0, borderRadius: {radius: 4, where: 'end'},
					                       pointPadding: 0.12, groupPadding: 0.04, maxPointWidth: 24, animation: false,
					                       dataLabels: {style: {color: '#45505c', fontSize: '11px', fontWeight: '700', textOutline: 'none'}}}},
					// 최댓값 하나에만 값 표시 (나머지는 툴팁·일별 표)
					series: [{data: data.map(function (v) {
						if (v === max && v > 0 && !labeled) { labeled = true; return {y: v, dataLabels: {enabled: true}}; }
						return v;
					})}]
				});
			}

			dailyChart('chartSaleCnt', '건', <?php echo json_encode($sale_cnt); ?>);
			dailyChart('chartSalePax', '명', <?php echo json_encode($sale_pax); ?>);
		});
		</script>

		<!-- dashboard functions -->
		<!-- <script src="js/pages/gebo_dashboard.js"></script> -->
		<script>
			
	window.onload = function () {
 
		var chart = new CanvasJS.Chart("chartContainer", {
			animationEnabled: true,
			theme: "light",
			title:{
				text: "현재월 실적(협력사)"
			},
			axisY:{
				includeZero: true
			},
			legend:{
				cursor: "pointer",
				verticalAlign: "center",
				horizontalAlign: "right",
				itemclick: toggleDataSeries
			},
			data: [{
				type: "column",
				name: "",
				indexLabel: "{y}",
				yValueFormatString: "",
				showInLegend: true,
				dataPoints: <?php echo json_encode($events, JSON_NUMERIC_CHECK); ?>
			}]
		});
		chart.render();
		var chart2 = new CanvasJS.Chart("chartContainer2", {
			animationEnabled: true,
			theme: "light",
			title:{
				text: "현재월 실적(직접예약)"
			},
			axisY:{
				includeZero: true
			},
			legend:{
				cursor: "pointer",
				verticalAlign: "center",
				horizontalAlign: "right",
				itemclick: toggleDataSeries
			},
			data: [{
				type: "column",
				name: "",
				indexLabel: "{y}",
				yValueFormatString: "",
				showInLegend: true,
				dataPoints: <?php echo json_encode($events2, JSON_NUMERIC_CHECK); ?>
			}]
		});
		chart2.render();
		function toggleDataSeries(e){
			if (typeof(e.dataSeries.visible) === "undefined" || e.dataSeries.visible) {
				e.dataSeries.visible = false;
			}
			else{
				e.dataSeries.visible = true;
			}
			chart.render();
			chart2.render();
		}
	 
	}
</script>

    </body>
</html>
