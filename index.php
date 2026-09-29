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
	$qry0 = "select sum(last_total) scnt from reserve_info where revDate = '$ymd' && parent='MAIN' && base_rate='USD' && rev_status !='CANCEL'";
    $rst0 = mysql_query($qry0,$dbConn);
	$row0 = mysql_Fetch_assoc($rst0);

	$qry1 = "select sum(last_total) scnt from reserve_info where substr(revDate,1,7) ='$ym' && parent='MAIN' && base_rate='USD' && rev_status !='CANCEL' ";
    $rst1 = mysql_query($qry1,$dbConn);
	$row1 = mysql_Fetch_assoc($rst1);
	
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

			$content .= "<table class='table table-borderless index_table_fixed'>
					<tr bgcolor=#FFFFFF>
						<td  height=22 width=80%><a href=".$url."no={$row1['seq_no']}&start=0&board_mode=view>$title</a> $new_icon</td>
						<td align=right width=20%><span class=stxt>$today2[1].$today2[2]</span></td>
					</tr>
					</table>
					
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
		AND A.stDate BETWEEN CURDATE() - INTERVAL 30 DAY AND CURDATE() + INTERVAL 30 DAY ";

	$due_bucket_sql = "CASE WHEN A.stDate <  CURDATE()                    THEN 'over'
	                        WHEN A.stDate <= CURDATE() + INTERVAL  7 DAY  THEN 'd07'
	                        WHEN A.stDate <= CURDATE() + INTERVAL 14 DAY  THEN 'd14'
	                        ELSE 'd30' END";

	$due_sum = array(
		'over' => array('cnt'=>0,'bal'=>0), 'd07' => array('cnt'=>0,'bal'=>0),
		'd14'  => array('cnt'=>0,'bal'=>0), 'd30' => array('cnt'=>0,'bal'=>0),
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
	$due_rows = array('over'=>array(), 'd07'=>array(), 'd14'=>array(), 'd30'=>array());
	while ($r = mysql_fetch_assoc($rst_duelist)) {
		$due_rows[$r['bk']][] = $r;
	}

	$due_tabs = array(
		'over' => array('label'=>'출발경과 (미수)', 'cls'=>'is-over'),
		'd07'  => array('label'=>'출발 7일 이내',   'cls'=>'is-warn'),
		'd14'  => array('label'=>'출발 8~14일',     'cls'=>'is-soon'),
		'd30'  => array('label'=>'출발 15~30일',    'cls'=>'is-far'),
	);

	// 기본 선택 = 건수가 있는 첫 구간
	$due_active = 'over';
	foreach ($due_tabs as $k => $v) {
		if ($due_sum[$k]['cnt'] > 0) { $due_active = $k; break; }
	}
?>

    <style>
		.index_div1 {/*border-top:1px solid #999;*/border-bottom:1px solid #999;padding:7px 7px 7px 0px;}
		.index_padding {padding-top:10px;}
		.index_margin-top {margin-top:10px;}
		.index_margin-bottom {margin-bottom:0px !important;}
		.index-border-bottom {border-bottom:1px solid #999;}
		.autocut{text-overflow:ellipsis;overflow:hidden;}
		.index_table_fixed {table-layout:fixed;white-space:nowrap;}
		.index_scroll {height: 200px;overflow-y: scroll;}
		.index_table_color {color:#eee;}
		.index_table_color a {text-decoration:none ; color:#eee;}
		.autocut a {text-decoration:none ; color:#333;}
		.index-margint-top {margin-top:0px !important;}

		/* 출발임박 미수금 요약 */
		.due-wrap {margin-top:6px;}
		.due-head {display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:10px;}
		.due-head .due-total {font-size:12px;color:var(--te-text-soft,#61718a);}
		.due-head .due-total b {font-family:var(--te-font-mono,Consolas,monospace);font-size:16px;color:var(--te-text,#15243b);}
		.due-grid {display:flex;flex-wrap:wrap;gap:12px;}
		.due-card {flex:1 1 190px;min-width:170px;background:var(--te-surface,#fff);border:1px solid var(--te-line,#d9e2ee);
		           border-radius:var(--te-radius-md,14px);box-shadow:var(--te-shadow-sm,0 8px 24px rgba(17,35,68,.08));
		           padding:14px 16px;position:relative;overflow:hidden;}
		.due-card:before {content:"";position:absolute;left:0;top:0;bottom:0;width:4px;background:var(--te-line-strong,#c4d2e3);}
		.due-card .due-label {font-size:12px;color:var(--te-text-soft,#61718a);letter-spacing:-.02em;}
		.due-card .due-amt {font-family:var(--te-font-mono,Consolas,monospace);font-variant-numeric:tabular-nums;
		                    font-size:21px;font-weight:700;line-height:1.3;color:var(--te-text,#15243b);}
		.due-card .due-cnt {font-size:12px;color:var(--te-text-soft,#61718a);}
		.due-card.is-over:before {background:var(--te-danger,#d85c5c);}
		.due-card.is-over .due-amt {color:var(--te-danger,#d85c5c);}
		.due-card.is-warn:before {background:var(--te-warning,#d1971b);}
		.due-card.is-warn .due-amt {color:var(--te-warning,#d1971b);}
		.due-card.is-soon:before {background:var(--te-info,#3f86f0);}
		.due-card.is-far:before  {background:var(--te-success,#20a36c);}
		.due-card {cursor:pointer;transition:box-shadow .18s ease,border-color .18s ease,transform .18s ease;}
		.due-card:hover {box-shadow:var(--te-shadow-md,0 18px 40px rgba(17,35,68,.12));}
		.due-card.is-active {border-color:var(--te-primary,#2f6fed);box-shadow:0 0 0 2px rgba(47,111,237,.16),var(--te-shadow-sm,0 8px 24px rgba(17,35,68,.08));}
		.due-card.is-active:after {content:"";position:absolute;left:50%;bottom:-1px;width:34px;height:3px;margin-left:-17px;
		                           border-radius:3px 3px 0 0;background:var(--te-primary,#2f6fed);}
		.due-caption {padding:11px 16px;border-bottom:1px solid var(--te-line,#d9e2ee);background:var(--te-surface-alt,#f8fbff);
		              font-size:13px;font-weight:700;color:var(--te-text,#15243b);}
		.due-caption .due-caption-sum {float:right;font-weight:400;font-size:12px;color:var(--te-text-soft,#61718a);
		                               font-family:var(--te-font-mono,Consolas,monospace);}
		.due-dot {display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:7px;vertical-align:middle;
		          background:var(--te-line-strong,#c4d2e3);}
		.due-dot.is-over {background:var(--te-danger,#d85c5c);}
		.due-dot.is-warn {background:var(--te-warning,#d1971b);}
		.due-dot.is-soon {background:var(--te-info,#3f86f0);}
		.due-dot.is-far  {background:var(--te-success,#20a36c);}
		.due-table {margin-top:14px;background:var(--te-surface,#fff);border:1px solid var(--te-line,#d9e2ee);
		            border-radius:var(--te-radius-md,14px);overflow:hidden;max-height:420px;overflow-y:auto;}
		.due-table table {margin:0;}
		.due-table th {font-size:12px;color:var(--te-text-soft,#61718a);background:var(--te-surface-alt,#f8fbff);white-space:nowrap;}
		.due-table td {font-size:12px;vertical-align:middle !important;}
		.due-table td.due-num {font-family:var(--te-font-mono,Consolas,monospace);font-variant-numeric:tabular-nums;text-align:right;}
		.due-table td.due-bal {color:var(--te-danger,#d85c5c);font-weight:700;}
		.due-table .due-pname {max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
		.due-dday {display:inline-block;min-width:52px;text-align:center;padding:2px 7px;border-radius:11px;
		           font-size:11px;font-weight:700;background:#eef3fa;color:#41597e;}
		.due-dday.is-over {background:#fbeaea;color:#b03d3d;}
		.due-dday.is-warn {background:#fdf3e0;color:#a2731a;}
		.due-empty {padding:22px;text-align:center;color:var(--te-text-soft,#61718a);font-size:12px;}
	</style>

<div id="contentwrapper" class="js-mainPage">
	<div class="main_content">
	   <div id="jCrumbs" class="breadCrumb module">
			<ul>
				<li>
					<a href="#"><i class="glyphicon glyphicon-home"></i></a>
				</li>
			</ul>
	   </div>
	   <!-- 바로가기 -->	 
	   <div class="row">
	       <div class="col-sm-12">
		       <h4 class="heading"><strong>바로가기</strong></h4>
		   </div>
	    </div>
		<div class="row index-margint-top">
			<div class="col-sm-12">
				<ul class="dshb_icoNav clearfix">
					<li><a href="base_reservation.php?division=3&pdx=2&sub=10&ty=1" style="background-image: url(img/gCons/bookmark.png)">예약등록</a></li>
					<li><a href="base_reservation_mylist.php?division=3&pdx=4&sub=10" style="background-image: url(img/gCons/addressbook.png)">MY 예약현황</a></li>
					
					<li><a href="employee_cal_mylist.php?division=6&pdx=3&sub=15" style="background-image: url(img/gCons/dollar.png)">MY 수금현황</a></li>
				</ul>
			</div>
		</div>
		<!-- 출발임박 미수금 -->
		<div class="row">
			<div class="col-sm-12">
				<h4 class="heading"><strong>출발임박 미수금</strong></h4>
			</div>
		</div>
		<div class="row index-margint-top">
			<div class="col-sm-12 due-wrap">
				<div class="due-head">
					<div style="font-size:12px;color:#61718a;">출발일 기준 최근 30일 ~ 향후 30일 · 인센티브 / 업체예약 제외</div>
					<div class="due-total">합계 <b><?=number_format($due_tot_bal,2)?></b> / <?=number_format($due_tot_cnt)?>건</div>
				</div>

				<div class="due-grid">
				<?php foreach ($due_tabs as $bk => $tab) { ?>
					<div class="due-card <?=$tab['cls']?><?=($bk == $due_active ? ' is-active' : '')?>" data-bk="<?=$bk?>">
						<div class="due-label"><?=$tab['label']?></div>
						<div class="due-amt"><?=number_format($due_sum[$bk]['bal'],2)?></div>
						<div class="due-cnt"><?=number_format($due_sum[$bk]['cnt'])?>건</div>
					</div>
				<?php } ?>
				</div>

			<?php foreach ($due_tabs as $bk => $tab) { ?>
				<div class="due-table table-responsive js-duePanel" data-bk="<?=$bk?>" <?=($bk == $due_active ? '' : 'style="display:none;"')?>>
					<div class="due-caption">
						<span class="due-dot <?=$tab['cls']?>"></span><?=$tab['label']?>
						<span class="due-caption-sum"><?=number_format($due_sum[$bk]['cnt'])?>건 · <?=number_format($due_sum[$bk]['bal'],2)?></span>
					</div>
					<table class="table table-hover table-condensed" style="margin-bottom:0;">
						<thead>
							<tr>
								<th style="width:70px;">D-DAY</th>
								<th style="width:100px;">출발일</th>
								<th style="width:150px;">예약코드</th>
								<th>상품명</th>
								<th style="width:90px;">예약자</th>
								<th style="width:100px;" class="text-right">총액</th>
								<th style="width:100px;" class="text-right">미수금</th>
								<th style="width:70px;">결제</th>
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
								<td><span class="due-dday <?=$dcls?>"><?=$dtxt?></span></td>
								<td><?=htmlspecialchars($d['stDate'])?></td>
								<td><a href="<?=$durl?>" target="_blank"><?=htmlspecialchars($d['reserveCode'])?></a></td>
								<td class="due-pname" title="<?=htmlspecialchars(strip_tags($d['p_name']))?>"><?=$dname?></td>
								<td><?=htmlspecialchars($d['book_pri'])?></td>
								<td class="due-num"><?=number_format((float)$d['last_total'],2)?></td>
								<td class="due-num due-bal"><?=number_format((float)$d['last_bal'],2)?></td>
								<td><span class="label label-default"><?=htmlspecialchars($d['payment_st'])?></span></td>
							</tr>
						<?php } if (count($due_rows[$bk]) == 0) { ?>
							<tr><td colspan="8" class="due-empty">해당 구간의 미수금 건이 없습니다.</td></tr>
						<?php } ?>
						</tbody>
					</table>
				</div>
			<?php } ?>
			</div>
		</div>

        <!-- 예약현황 -->
		<div class="row">
	       <div class="col-sm-12">
				<h4 class="heading"><strong>예약현황</strong></h4>
		    </div>
	    </div>
		<div class="row index-margint-top">
			<div class="col-sm-12">
				<div class="col-sm-12 tac">
					<div class="col-sm-4 index_div1">
						<table class="table table-borderless index_margin-bottom">
							<tr>
								<td class="text-left index-border-bottom index_table_color" width="100%" bgcolor="#2e6da4" ><strong>Daily Sale<strong></td>
							</tr>
							<tr>
								<td width="100%" style="padding-top:10px;">
								    <table class="table table-borderless index_margin-bottom">
										<tr>
											<td><i class="fa fa-dollar fa-2x"></i></td>
											<td class="text-left" width="29%"><?php echo  number_format($row0['scnt'],2) ?></</td>
											<td><i class="fas fa-male fa-2x"></i><i class="fas fa-male fa-2x"></i><i class="fas fa-male fa-2x"></i></td>
											<td><?php echo $row11['cnt'];?></td>
											<td><i class="fas fa-male fa-2x"></i></td>
											<td><?php echo $row00['cnt'];?></td>
										</tr>
									</table>
								</td>
							</tr>
							
						</table>
					</div>
					<div class="col-sm-4 index_div1">
						<table class="table table-borderless index_margin-bottom">
							<tr>
								<td class="text-left index-border-bottom index_table_color" width="100%" bgcolor="#2e6da4"><strong>Monthly Sale<strong></td>
							</tr>
							<tr>
								<td width="100%" style="padding-top:10px;">
								    <table class="table table-borderless index_margin-bottom">
										<tr>
											<td><i class="fa fa-dollar fa-2x"></i></td>
											<td class="text-left" width="29%"><?php echo  number_format($row1['scnt'],2) ?></</td>
											<td><i class="fas fa-male fa-2x"></i><i class="fas fa-male fa-2x"></i><i class="fas fa-male fa-2x"></i></td>
											<td><?php echo $row2['cnt'];?></td>
											<td><i class="fas fa-male fa-2x"></i></td>
											<td><?php echo $row6['cnt'];?></td>
										</tr>
									</table>
								</td>
							</tr>
							
						</table>
					</div>
					<div class="col-sm-4 index_div1">
						<table class="table table-borderless index_margin-bottom">
							<tr>
								<td class="text-left index-border-bottom index_table_color" width="100%" bgcolor="#2e6da4"><strong>Weekly Sale<strong></td>
							</tr>
							<tr>
								<td width="100%" style="padding-top:10px;">
								    <table class="table table-borderless index_margin-bottom">
										<tr>
											<td><i class="fa fa-dollar fa-2x"></i></td>
											<td class="text-left" width="35%"><?php echo  number_format($row11['scnt'],2) ?></td>
											<td><i class="fas fa-male fa-2x"></i><i class="fas fa-male fa-2x"></i><i class="fas fa-male fa-2x"></i></td>
											<td><?php echo $row5['cnt'];?></td>
											<td><i class="fas fa-male fa-2x"></i></td>
											<td><?php echo $row7['cnt'];?></td>
										</tr>
									</table>
								</td>
							</tr>
							
						</table>
					</div>
				</div>
				<br />
				<br />
				<br />
				<br />
				<div class="col-sm-12 tac index_margin-top">
					<table class="table table-borderless index_margin-bottom">
						<tr>
							<td width="100%" style="padding-top:50px;">
							  
							</td>
						</tr>
						
					</table>
				</div>
			</div>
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
		</div>
    <!--    <div class="col-sm-12">git
		  <div class="col-sm-4">
					<div id="chartContainer" style="height: 370px; width: 100%;"></div>
		  </div>
		   <div class="col-sm-8">
					<div id="chartContainer2" style="height: 370px; width: 100%;"></div>
		  </div>
		<div>
		<!-- 게시판 -->
		<div class="row">
	       <div class="col-sm-12">
				<h4 class="heading"><strong>게시판</strong></h4>
		    </div>
	    </div>
		<div class="row index-margint-top">
			<div class="col-sm-12">
				<div class="col-sm-3 index_scroll">
					<table class="table table-borderless">
						<tr>
							<td class="text-left index-border-bottom index_table_color"  bgcolor="#2e6da4"><strong>단체문의<strong></td>
							<td class="text-right index-border-bottom index_table_color" bgcolor="#2e6da4"><strong><a href="board_list.php?division=8&pdx=3&sub=10&table_id=35">더보기</a><strong></td>
						</tr>
						<?php printBoard('35'); ?>
					</table>
				</div>
				<div class="col-sm-3 index_scroll">
					<table class="table table-borderless">
						<tr>
							<td class="text-left index-border-bottom index_table_color"  bgcolor="#2e6da4"><strong>신상품게시판<strong></td>
							<td class="text-right index-border-bottom index_table_color" bgcolor="#2e6da4"><strong><a href="board_list.php?division=8&pdx=1&sub=28&table_id=80">더보기</a><strong></td>
						</tr>
						<?php printBoard('80'); ?>
					</table>
				</div>
				<div class="col-sm-3 index_scroll">
					<table class="table table-borderless">
						<tr>
							<td class="text-left index-border-bottom index_table_color"  bgcolor="#2e6da4"><strong>사내공지<strong></td>
							<td class="text-right index-border-bottom index_table_color" bgcolor="#2e6da4"><strong><a href="board_list.php?division=8&pdx=1&sub=15&table_id=15">더보기</a><strong></td>
						</tr>
						<?php printBoard('15'); ?>
						
					</table>
				</div>
				<div class="col-sm-3 index_scroll">
					<table class="table table-borderless">
						<tr>
							<td class="text-left index-border-bottom index_table_color"  bgcolor="#2e6da4"><strong>문의게시판<strong></td>
							<td class="text-right index-border-bottom index_table_color" bgcolor="#2e6da4"><strong><a href="board_list.php?division=8&pdx=1&sub=10&table_id=01">더보기</a><strong></td>
						</tr>
						<?php printBoard('01'); ?>
					</table>
				</div>
			</div>
		</div>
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
