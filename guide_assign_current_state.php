<?php
    include "include/header.php";
	
	if ($_COOKIE['MEMLOGIN_ADMIN_PURUN'] != "") {
	} else {
        echo "<meta http-equiv='refresh' content='0; url=./login.php'>";
		exit;
	}
    if (!hasMenuAccess($division, $pdx, $sub)) {
		$goUrl_1 = "index.php";
		Misc::jvAlert("권한이 있는 메뉴가 아닙니다. 확인후 사용하세요.!!","");
		echo "<meta http-equiv='refresh' content='0; url=$goUrl_1'>";
		exit;
    }

    if($StartYMD)
	{
		$start_date = $StartYMD." "."00:00:01";
		$stop_date = $EndYMD." "."23:59:59";	
	}
	else
	{
		$year = date("Y");
		$month = date("m");
		$day = date("d");

		$StartYMD = date("Y-m-d",mktime(0,0,0,$month,$day -4,$year));
		$EndYMD = date("Y-m-d",mktime(0,0,0,$month,$day +60,$year));

	}
	//$StartYMD = "2019-09-01";
	//$EndYMD = "2019-09-21";
	// 1주일간 뽑아내기
    $cur_day = date("w",mktime(0,0,0,$month,$day,$year));
    $now = date("Y-m-d",mktime(0,0,0,$month,$day,$year));
    $minus_day = 14 - $cur_day;
    $week_first = date("m / d / Y",mktime(0,0,0,$month,$day - $cur_day,$year));
    $week_last = date("m / d / Y",mktime(0,0,0,$month,$day + $minus_day,$year));

	
	// [튜닝] 날짜 수 계산을 DB 숫자생성 쿼리 대신 PHP로 처리
	$totalDay = (int)floor((strtotime($EndYMD) - strtotime($StartYMD)) / 86400) + 1;
	if ($totalDay < 0) $totalDay = 0;

	$total_td = 150 + (($totalDay+1) * 60);

   
?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/datatables/1.10.16/js/jquery.dataTables.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/datatables/1.10.16/js/dataTables.fixedHeader.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/datatables/1.10.16/js/dataTables.fixedColumns.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/datatables/1.10.16/css/dataTables.bootstrap4.min.css">
<style>
    /*div.dt-buttons {
        float: right;
        padding-bottom: 10px;
    }*/

    .tableFixHead {
        overflow: auto; /*  x, y축 모두 auto로 설정 */
        height: 600px;
    }

    .tableFixHead thead th {
        position: sticky;
        top: 0;
        background: #eee;
        border: 0.05em solid #848484;
        z-index: 1; /* 헤더 z-index */
    }
     /* 가이드 컬럼 고정 */
    .tableFixHead tbody td:first-child,
    .tableFixHead thead th:first-child
     {
        position: sticky;
        left: 0;
        background-color: #f0f0f0;
        z-index: 2; /* 가이드 컬럼 z-index (헤더보다 높게) */
    }
     /* 헤더의 첫 번째 셀 (가이드) */
     .tableFixHead thead th:first-child{
        z-index:3; /* 최상위 z-index */
     }

    table.dataTable thead tr th,
    table.dataTable thead td,
    table.dataTable tbody tr td {
        border-bottom: 1px solid #111;
        padding: 1px 1px;
        box-sizing: border-box; /* padding, border가 width/height에 포함되도록 */
    }
    /* DataTables 1.13+ 에서는 아래 설정이 필요할 수 있습니다. */
    table.dataTable.fixedHeader-floating,
    table.dataTable.fixedHeader-locked {
      z-index: 99999 !important;
    }


    div.dataTables_wrapper {
        margin: 0 auto;
    }
    /* 가이드 x 상품 교차표 */
    #chartPivot { max-height: 420px; overflow: auto; margin-top: 10px; }
    #chartPivot table { font-size: 11px; margin-bottom: 0; width: auto; }
    #chartPivot thead th {
        position: sticky; top: 0; z-index: 1;
        background: #eee; white-space: nowrap; padding: 3px 6px; font-weight: 700;
    }
    #chartPivot tbody td, #chartPivot tfoot td {
        padding: 2px 6px; text-align: right; white-space: nowrap;	
    }
    #chartPivot thead th:first-child,
    #chartPivot tbody td:first-child,
    #chartPivot tfoot td:first-child {
        position: sticky; left: 0; z-index: 2; background: #f0f0f0; text-align: left;
    }
    #chartPivot thead th:first-child { z-index: 3; }
    #chartPivot tfoot td { position: sticky; bottom: 0; background: #f7f7f7; font-weight: 700; }
    #chartPivot .gp-tot  { font-weight: 700; }
    #chartPivot .gp-zero { color: #ccc; }
    .gp-chip {
        display: inline-block; width: 8px; height: 8px; margin-right: 4px; border-radius: 2px;
    }
    /* 차트 범례 - 상품명은 진하게 */
    #chartLegend table { width: auto; }
    #chartLegend .legendLabel {
        color: #0b0b0b;
        font-weight: 700;
        padding: 0 12px 0 4px;
        white-space: nowrap;
    }
	.guide-tour-day {
		background-color: #ffcccc;
		vertical-align: top;
	}
	.guide-tour-item {
		display: block;
		background: #fff;
		border: 1px solid #e58c8c;
		border-radius: 3px;
		color: #064780;
		font-size: 8pt;
		line-height: 1.25;
		margin: 2px;
		padding: 2px 4px;
		text-align: left;
		white-space: normal;
		word-break: keep-all;
	}
    /* 필요하다면 아래처럼 최소/최대 너비를 설정해 줄 수 있습니다.
    td, th {
      min-width: 50px;  가장 좁은 셀의 너비
      max-width: 200px;  넓은 셀의 최대 너비
    }
    */
</style>
	<div id="contentwrapper" class="reservationDetailForm">
		<div class="main_content">
			<div id="jCrumbs" class="breadCrumb 
			module">
				<ul>
					<li><a href="/admin"><i class="glyphicon glyphicon-home"></i></a></li>
					<li><a href="#">행사배정관리</a></li>
					<li>가이드배정현황</li>
				</ul>
			</div>
			<div class="row">
				<div class="col-sm-12 col-md-12">
					<form action="" name="frmName" method="post">
						<input type="hidden" name="mode" value="search">
						<table class="table table-bordered table-condensed">
							<tr>
							    <td width="10%" class="titletd text-center">출발일</td>
								<td width="40%" class="">
									<div class="row">
                                        <div class="col-sm-12">
                                            <div class="input-group input-group-sm">
                                                <div class="row">
										<div class="col-sm-6">
											<input type="text" id="startDate1" name="StartYMD" class="inpubase tourDate1" placeholder="시작일" value="<?= $StartYMD ?>" autocomplete=off />
										</div>
										<div class="col-sm-6">
											<input type="text" id="endDate" name="EndYMD" class="inpubase tourDate1" placeholder="마지막일" autocomplete=off value="<?= $EndYMD ?>"/>
										</div>
									</div>
                                            </div>
                                        </div>
                                    </div>
								</td>
								<?php if ($user_dbinfo['division'] != "guide") { ?>
								<td width="10%" class="titletd text-center">가이드</td>
								<td width="40%" class="no-right-border">
									<select class="form-control" name="guideSelect">
										<option value="" selected>- 가이드선택 -</option>
										<?=printGuideSelect($guideSelect)?>
									</select>
								</td>
								<?php } else  {?>
								<td width="10%" class="titletd text-center">가이드</td>
								<td width="40%" class="no-right-border">
									<?=$user_dbinfo['kor_name']?>
									<input type="hidden" id="guideSelect" name="guideSelect"  value="<?=$user_dbinfo['userid']?>"/>
								</td>
								<?php } ?>
							</tr>
									
							<tr>
								<td colspan="4" class="text-center"><button type='submit' class="btn btn-primary btn-sm btn1">검색(반드시 2개월 이상 조회하세요!!!)</button></td>
							</tr>
						</table>
					</form>
					<br />
					<div class="row">
						<div class="col-sm-12">
							<div class="panel panel-default">
								<div class="panel-heading" style="padding:6px 10px;">
									<b>가이드별 · 상품별 배정 건수</b>
									<small class="text-muted">&nbsp;Assignments by guide &amp; product (<?=$StartYMD?> ~ <?=$EndYMD?>)</small>
									<a href="javascript:void(0)" id="chartToggle" class="pull-right">접기/펴기</a>
								</div>
								<div class="panel-body" id="chartBody" style="padding:8px;">
									<div id="chartLegend" style="font-size:11px;margin-bottom:6px;"></div>
									<div id="guideChart" style="width:100%;"></div>
									<div id="chartPivot"></div>
								</div>
							</div>
						</div>
					</div>
					<div class="row" style="overflow:scroll;">
						<div class="col-sm-12 tableFixHead" >
						    <table id="guide_table" class="table table-striped table-bordered text-center ">
                                <thead>
                                    <tr>
                                        
                                        <?php
												
												$sDate = $StartYMD;
												echo "<th style='position: sticky;margin:0;border:0.05em solid #848484;'  align=center>가 이 드</th>";
												for($i=0; $i<$totalDay; $i++)
												{

													$sDate2 = explode("-",$sDate);

													$pdate  = date("Y-m-d",mktime (0,0,0,$sDate2[1]  , $sDate2[2]+$i, $sDate2[0]));

													$month  = date("m",mktime (0,0,0,$sDate2[1]  , $sDate2[2]+$i, $sDate2[0]));	
													$day  = date("d",mktime (0,0,0,$sDate2[1]  , $sDate2[2]+$i, $sDate2[0]));	

													$yoil = date("w", mktime (0,0,0,$sDate2[1]  , $sDate2[2]+$i, $sDate2[0]));
													
													$week = array("일", "월", "화", "수", "목", "금", "토");

													$yoil = $week[date("w", mktime (0,0,0,$sDate2[1]  , $sDate2[2]+$i, $sDate2[0]))];


													if($yoil == "일")
													{
														$day = "<font style='font-size:7pt;color:red'>$month/$day<br>($yoil)</font>";
													} else if($yoil == "토")
													{
														$day = "<font style='font-size:7pt;color:blue'>$month/$day<br>($yoil)</font>";
													}
													else
													{
														$day = "<font style='font-size:7pt'>$month/$day<br>($yoil)</font>";
													}
													if ($pdate == $now) {
														echo "<th style='border:0.05em solid #848484;background-color:#DDA0DD;' align=center>$day</th>";

													} else {
													    echo "<th style='border:0.05em solid #848484;' align=center>$day</th>";
													}
												}


											?>
											
                                    </tr>
                                </thead>
                                <tbody>
 <?php

		$vDate = $StartYMD;
		if ($guideSelect != "") {
		    $guideqry = " && a.guide_id = '$guideSelect'";
		}

		$zip_qry1 = "select a.*,b.kor_name from tour_guide a, member_list b ,tour_car c 
											where a.guide_id=b.userid && division='guide'
											&& a.p_code=c.p_code && a.stDate=c.stDate && a.grand_eCode =c.grand_eCode
										    && a.sub_eCode = c.sub_eCode	&& a.stDate between '$StartYMD' and '$EndYMD'
											&& exists (
												select 1 from reserve_info ri
												where ri.reserveCode = c.reserveCode
												&& ri.p_code = c.p_code
												&& ri.stDate = c.stDate
												&& ri.rev_status != 'CANCEL'
											)
											$guideqry
											group by a.guide_id";
		
		/*$zip_qry1 = "select a.*,b.kor_name from tour_guide a, member_list b 
											where a.guide_id=b.userid && division='guide' 
											&& a.stDate between '2019-09-01' and '2019-09-20' 
											group by a.guide_id";*/
		//echo $totalDay ;
		///echo $zip_qry1;
		$zip_rst1 = mysql_query($zip_qry1,$dbConn);

		// --- Helper Function (Highly Recommended) ---
	// --- Helper Function (Highly Recommended) ---
	function getTourCellContent($row, $guideId) {
		if (!$row) {
			return "<td style='border:1px dotted black;' align=center'>&nbsp;<br /></td>";
		}

		$pCode = $row['p_code'];
		$productInfo = getProductMaster($pCode);
		$addDate = isset($productInfo['p_day']) ? $productInfo['p_day'] : 1;  // PHP 5.5 compatible

		$link = sprintf(
			"<a href=\"javascript:openwin('%s','%s','%s','%s')\">%s</a>",
			htmlspecialchars($row['grand_eCode']),
			htmlspecialchars($row['p_code']),
			htmlspecialchars($row['sub_eCode']),
			htmlspecialchars($guideId),
			htmlspecialchars($row['p_name']) //use p_name from the query result
		);

		return "<td colspan='{$addDate}' style='border:1px dotted black;' align=center bgcolor=#FFFF99'>{$link}</td>";
	}


	// --- Main Logic ---

	// [튜닝] 가이드×날짜별 반복 쿼리(가이드수×기간일수 회) → 기간 전체 1회 조회 후 맵 사용
	$guideqry_a = "";
	if ($guideSelect != "") {
		$guideSelect_escaped = mysql_real_escape_string($guideSelect, $dbConn);
		$guideqry_a = " AND a.guide_id = '$guideSelect_escaped'";
	}
	$tourMap = array(); // [guide_id][stDate] = 해당일 투어 행 배열
	$batch_qry = "SELECT a.*, p.p_name, p.p_day,
		  (
			  SELECT COUNT(DISTINCT c2.seq_no)
			  FROM tour_car c2, reserve_info ri2
			  WHERE c2.grand_eCode = a.grand_eCode
			  AND c2.sub_eCode = a.sub_eCode
			  AND c2.p_code = a.p_code
			  AND c2.stDate = a.stDate
			  AND ri2.reserveCode = c2.reserveCode
			  AND ri2.p_code = c2.p_code
			  AND ri2.stDate = c2.stDate
			  AND ri2.rev_status != 'CANCEL'
		  ) as pax_cnt
		  FROM tour_guide a
		  LEFT JOIN product_master p ON a.p_code = p.p_code
		  WHERE a.stDate BETWEEN '$StartYMD' AND '$EndYMD'
		  $guideqry_a
		  AND EXISTS (
			  SELECT 1
			  FROM tour_car c, reserve_info ri
			  WHERE c.grand_eCode = a.grand_eCode
			  AND c.sub_eCode = a.sub_eCode
			  AND c.p_code = a.p_code
			  AND c.stDate = a.stDate
			  AND ri.reserveCode = c.reserveCode
			  AND ri.p_code = c.p_code
			  AND ri.stDate = c.stDate
			  AND ri.rev_status != 'CANCEL'
		  )
		  ORDER BY a.guide_id ASC, a.stDate ASC, a.bus_num ASC, a.p_code ASC";
	$batch_rst = mysql_query($batch_qry, $dbConn);
	$gpAll = array();   // 차트용 원본 배정행 (배정행 1건 = 1건)
	if ($batch_rst) {
		while ($trow = mysql_fetch_assoc($batch_rst)) {
			$gpAll[] = $trow;
			// 여러 날짜 상품(p_day>1)은 진행되는 날짜마다 전부 등록한다
			$pday = intval($trow['p_day']);
			if ($pday < 1) $pday = 1;
			for ($d = 0; $d < $pday; $d++) {
				$dt = date("Y-m-d", strtotime($trow['stDate']." +".$d." day"));
				if ($dt < $StartYMD || $dt > $EndYMD) continue;   // 조회기간 밖은 버림
				$tourMap[$trow['guide_id']][$dt][] = array('row' => $trow, 'dayNo' => $d + 1, 'pday' => $pday);
			}
		}
	}

	while ($zip_row1 = mysql_fetch_assoc($zip_rst1)) {
    $guideId = $zip_row1['guide_id'];
    $guideName = htmlspecialchars($zip_row1['kor_name']);
    $guideNameMap[$guideId] = $zip_row1['kor_name'];
    $content = "";

    for ($k = 0; $k < $totalDay; $k++) {
        $vDate2 = explode("-", $vDate);
        $choose_date = date("Y-m-d", mktime(0, 0, 0, $vDate2[1], $vDate2[2] + $k, $vDate2[0]));

        // [튜닝] 일자별 개별 쿼리 제거 — 위에서 일괄 조회한 맵 사용
        $dayTours = isset($tourMap[$guideId][$choose_date]) ? $tourMap[$guideId][$choose_date] : array();

        $tourLinks = "";
		$i = 1;
        foreach ($dayTours as $item) {
			$tour = $item['row'];
			$tourName = ($tour['p_name'] != "") ? $tour['p_name'] : $tour['p_code'];
			$tourTitle = ($tour['p_name'] != "") ? strip_tags($tourName, '<br><b><strong><i><em><u><span><font>') : htmlspecialchars($tourName);
			$paxCnt = isset($tour['pax_cnt']) ? intval($tour['pax_cnt']) : 0;
			$paxText = ($paxCnt > 0) ? " (".$paxCnt."명)" : "";
			// 여러 날짜 상품은 몇 일차인지 표시 (매일 반복 표시하므로 구분이 필요)
			$dayText = ($item['pday'] > 1) ? " [".$item['dayNo']."/".$item['pday']."일차]" : "";
			$tourLinks .= sprintf(
				"<a class=\"guide-tour-item\" href=\"javascript:openwin('%s','%s','%s','%s')\">%s</a>",
				htmlspecialchars($tour['grand_eCode']),
				htmlspecialchars($tour['p_code']),
				htmlspecialchars($tour['sub_eCode']),
				htmlspecialchars($guideId),
				$i.". ".$tourTitle.$paxText.$dayText
			);
			$i++;
		}

        if ($tourLinks != "") {
            $content .= "<td class='guide-tour-day' style='border:1px dotted black;' align=center'>";
            $content .= $tourLinks;
            $content .= "</td>";
        } else {
            $content .= "<td style='border:1px dotted black;' align=center'>&nbsp;<br /></td>"; // Empty cell
        }
    }

    echo "<tr>
            <td align=left style='border:0.05em solid #848484;'><font style='font-size:8pt'>&nbsp;{$guideName}({$guideId})</font></td>
            {$content}
          </tr>";
    unset($content);
}

	/* ===== 가이드별 · 상품별 배정 건수 집계 (배정행 1건 = 1건, 달력표 항목과 1:1) ===== */
	$gpProdTotal = array();   // 상품명 => 전체 건수 (색 슬롯 배정 순서)
	$gpByGuide   = array();   // guide_id => 상품별 건수
	$gpCntGuide  = array();   // guide_id => 총 건수
	$gpPaxGuide  = array();   // guide_id => 총 인원
	$gpPaxSeen   = array();   // 인원은 행사 단위로 1회만 합산 (버스별 행마다 같은 값이 들어옴)
	$gpStartList = array();   // guide_id => 출발일 => 상품명 목록 (툴팁용)
	foreach ($gpAll as $gpRow) {
		$gid = $gpRow['guide_id'];
		if ($gid == "") continue;

		$pn = trim(strip_tags($gpRow['p_name']));
		if ($pn == "") $pn = "(상품없음)";

		$gpByGuide[$gid][$pn] = (isset($gpByGuide[$gid][$pn]) ? $gpByGuide[$gid][$pn] : 0) + 1;
		$gpProdTotal[$pn]     = (isset($gpProdTotal[$pn])     ? $gpProdTotal[$pn]     : 0) + 1;
		$gpCntGuide[$gid]     = (isset($gpCntGuide[$gid])     ? $gpCntGuide[$gid]     : 0) + 1;

		$gpStartList[$gid][$gpRow['stDate']][] = $pn;

		$gpKey = $gid."_".$gpRow['grand_eCode']."_".$gpRow['sub_eCode']."_".$gpRow['p_code']."_".$gpRow['stDate'];
		if (!isset($gpPaxSeen[$gpKey])) {
			$gpPaxSeen[$gpKey] = 1;
			$gpPaxGuide[$gid] = (isset($gpPaxGuide[$gid]) ? $gpPaxGuide[$gid] : 0) + intval($gpRow['pax_cnt']);
		}
	}

	$gpRows = array();
	foreach ($gpCntGuide as $gid => $gpCnt) {
		$gpNm = isset($guideNameMap[$gid]) ? $guideNameMap[$gid] : $gid;

		// 툴팁용: 배정 시작일 기준 1건씩 (일차는 집계 기준이 아니므로 날짜마다 중복 계상하지 않는다)
		$gpItemsOut = array();
		if (isset($gpStartList[$gid])) {
			ksort($gpStartList[$gid]);
			foreach ($gpStartList[$gid] as $gpDate => $gpPns) {
				foreach ($gpPns as $gpPn) {
					$gpItemsOut[] = array(
						'd'  => str_replace("-", "/", substr($gpDate, 5)),
						'pn' => $gpPn
					);
				}
			}
		}

		$gpRows[] = array(
			'label' => $gpNm."(".$gid.") ".$gpCnt."건",   // y축 눈금
			'gname' => $gpNm."(".$gid.")",                 // 툴팁 헤더
			'cnt'   => $gpCnt,
			'pax'   => isset($gpPaxGuide[$gid]) ? $gpPaxGuide[$gid] : 0,
			'prod'  => $gpByGuide[$gid],
			'items' => $gpItemsOut
		);
	}
	arsort($gpProdTotal);
	$gpProds = array_keys($gpProdTotal);
	usort($gpRows, function($a, $b) { return $b['cnt'] - $a['cnt']; });   // 건수 많은 가이드가 위로

?>
		


								</tbody>
                
                            </table>
                            
						</div>
					</div>
				</div><!-- -->
			</div>                
		</div>

	</div>
    <?php
		include "include/side_m.php"
	?>
    <script src="/lib/flot/jquery.flot.stack.min.js"></script>
    <script>
		// --- 가이드별 x 상품별 배정 건수 차트 (Flot, header.php 에서 이미 로드됨) ---
		// DataTable 초기화에서 예외가 나도 차트는 그려지도록 별도 ready 블록에서 먼저 실행한다.
		$(document).ready(function () {
			var chartRows  = <?=json_encode($gpRows, JSON_UNESCAPED_UNICODE)?>;
			var chartProds = <?=json_encode($gpProds, JSON_UNESCAPED_UNICODE)?>;
			var $box = $('#guideChart');
			if (!chartRows || !chartRows.length) {
				$box.html('<div class="text-center text-muted" style="padding:20px;">조회된 배정 내역이 없습니다.</div>');
				return;
			}

			// 상품 8종 이하면 고정 팔레트, 그 이상이면 색상환을 균등 분할해 생성한다.
			// Flot 의 $.color.parse() 는 hsl() 문자열을 못 읽으므로 반드시 hex 로 넘긴다.
			var palette8 = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#4a3aa7', '#e34948'];
			var hslHex = function (h, s, l) {
				var a = s * Math.min(l, 1 - l);
				var f = function (k0) {
					var k = (k0 + h / 30) % 12;
					var c = l - a * Math.max(-1, Math.min(k - 3, 9 - k, 1));
					return ('0' + Math.round(255 * c).toString(16)).slice(-2);
				};
				return '#' + f(0) + f(8) + f(4);
			};
			var n = chartProds.length;
			var colorOf = function (i) {
				if (n <= palette8.length) { return palette8[i]; }
				// 인접 상품끼리 색상각이 좁아지므로 명도를 번갈아 줘서 경계를 살린다
				return hslHex((i * 360 / n + 205) % 360, 0.62, (i % 2 ? 0.34 : 0.47));
			};

			var esc = function (t) { return $('<div></div>').text(t).html(); };

			var ticks = $.map(chartRows, function (r, i) {
				return [[chartRows.length - 1 - i, r.label]];   // 건수 많은 가이드가 위로
			});
			var series = $.map(chartProds, function (pn, si) {
				return {
					label: pn,
					color: colorOf(si),
					data: $.map(chartRows, function (r, i) {
						return [[r.prod[pn] || 0, chartRows.length - 1 - i]];
					})
				};
			});

			$box.height(Math.max(140, chartRows.length * 30 + 40));
			$.plot($box, series, {
				series: {
					stack: true,
					bars: { show: true, horizontal: true, barWidth: 0.6, align: 'center', lineWidth: 0, fill: 1 }
				},
				xaxis: { min: 0, tickDecimals: 0, font: { size: 11, color: '#898781' } },
				yaxis: { ticks: ticks, font: { size: 11, color: '#52514e' } },
				grid:  { hoverable: true, borderWidth: 0, color: '#e1e0d9' },
				legend: { container: $('#chartLegend'), noColumns: 5 }
			});

			var $tip = $('<div></div>').css({
				position: 'absolute', display: 'none', padding: '6px 9px', fontSize: '11px',
				lineHeight: '1.5', whiteSpace: 'normal', maxWidth: '440px',
				background: '#0b0b0b', color: '#fff', borderRadius: '3px', zIndex: 100000
			}).appendTo('body');

			$box.on('plothover', function (e, pos, item) {
				if (!item) { $tip.hide(); return; }
				var r  = chartRows[item.dataIndex];
				var pn = chartProds[item.seriesIndex];

				// 헤더: 가이드명(ID) [가리킨 상품 건수] · 전체 건수 / 인원
				var html = '<div style="font-weight:700;border-bottom:1px solid #444;padding-bottom:3px;margin-bottom:3px">'
						 + esc(r.gname) + ' <span style="color:#ff9d3c;">' + (r.prod[pn] || 0) + '건</span>'
						 + ' · 전체 ' + r.cnt + '건 / ' + r.pax + '명</div>';

				// 본문: 날짜별로 같은 상품을 묶어 '상품명 N건' 만 표시 (가리킨 상품은 주황 볼드)
				var curDate = null, order = [], cntMap = {};
				var flush = function () {
					if (curDate === null) return;
					var line = $.map(order, function (name) {
						var on = (name === pn);
						return '<span style="' + (on ? 'color:#ff9d3c;font-weight:700;' : '') + '">'
							 + esc(name) + ' ' + cntMap[name] + '건</span>';
					});
					html += '<div style="margin-bottom:1px;"><span style="color:#5aa9ff;font-weight:700;">'
						  + curDate + '</span> ' + line.join(' / ') + '</div>';
				};
				$.each(r.items, function (i, x) {
					if (x.d !== curDate) { flush(); curDate = x.d; order = []; cntMap = {}; }
					if (!cntMap.hasOwnProperty(x.pn)) { cntMap[x.pn] = 0; order.push(x.pn); }
					cntMap[x.pn]++;
				});
				flush();

				$tip.html(html).show();

				// 목록이 길어지면 화면 밖으로 나가지 않게 위치 보정
				var top  = item.pageY - 20;
				var left = item.pageX + 12;
				var maxTop  = $(window).scrollTop() + $(window).height() - $tip.outerHeight() - 8;
				var maxLeft = $(window).scrollLeft() + $(window).width() - $tip.outerWidth() - 8;
				if (top  > maxTop)  { top  = Math.max($(window).scrollTop() + 8, maxTop); }
				if (left > maxLeft) { left = Math.max($(window).scrollLeft() + 8, maxLeft); }
				$tip.css({ top: top, left: left });
			});

			// --- 가이드 x 상품 교차표 (차트와 같은 데이터로 생성) ---
			var prodTot = $.map(chartProds, function (pn) {
				var t = 0;
				$.each(chartRows, function (i, r) { t += (r.prod[pn] || 0); });
				return t;
			});
			var grandTot = 0;
			$.each(chartRows, function (i, r) { grandTot += r.cnt; });

			var h = ['<table class="table table-bordered table-condensed table-striped"><thead><tr><th>가이드</th><th>합계</th>'];
			$.each(chartProds, function (i, pn) {
				h.push('<th><span class="gp-chip" style="background:' + colorOf(i) + '"></span>' + esc(pn) + '</th>');
			});
			h.push('</tr></thead><tbody>');
			$.each(chartRows, function (i, r) {
				h.push('<tr><td>' + esc(r.label) + '</td><td class="gp-tot">' + r.cnt + '</td>');
				$.each(chartProds, function (j, pn) {
					var v = r.prod[pn] || 0;
					h.push(v ? '<td>' + v + '</td>' : '<td class="gp-zero">-</td>');
				});
				h.push('</tr>');
			});
			h.push('</tbody><tfoot><tr><td>합계</td><td>' + grandTot + '</td>');
			$.each(prodTot, function (i, v) { h.push('<td>' + v + '</td>'); });
			h.push('</tr></tfoot></table>');
			$('#chartPivot').html(h.join(''));

			$box.on('mouseleave', function () { $tip.hide(); });

			$('#chartToggle').on('click', function () { $('#chartBody').slideToggle(); });
		});
	</script>
    <script>
		$(document).ready(function () {
            pt.initReservationList()
            
            pt.initReservationDetail()
			
			var dateToday = new Date()
			    $('.tourDate1').datepicker({
					format: "yyyy-mm-dd",
					autoclose: true
				
			    });
				$('.tourDate2').datepicker({
					format: "yyyy-mm-dd",
					autoclose: true
					
			    });
            var hh  =window.innerHeight-150;
			
            //var args = {paging:false, ordering:false, info:false,scrollX:true,scrollY: 200};
            /* var table = $('#guide_table').DataTable({
                    scrollY:        hh+"px",
					scrollX:        true,
					scrollCollapse: true,
					paging:         false,
                    bSort : false,
					fixedColumns:   {
						leftColumns: 1
					
					}
			  
			   
			 }); */
			 var table = $('#guide_table').DataTable({
                    scrollY:        600,
					scrollX:        true,
					scrollCollapse: true,
					paging:         false,
					fixedColumns: {
					  leftColumns: 1
					},
					sort : false,
					autoWidth: false,
					columnDefs: [
						{ width: 150, targets: 0 }
					],
					fixedHeader: {
						header: true
					},
					
					fixedColumns: true
			   
			 });
			
		});
		var ctr=0;
        function openwin(grand_eCode,p_code,s_code,gid) { 
	       var winName = "all_"+(ctr++);
		   window.open("guide_assign_customer1.php?division=<?=$division?>&pdx=<?=$pdx?>&sub=<?=$sub?>&g_code="+grand_eCode+"&s_code="+s_code+"&p_code="+p_code+"&gid="+gid,winName,"width=1050,height=700,scrollbars=1");
	    }
	</script>
    </body>
</html>
