<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 40);

    /* 상품/예약별 업체 마진
     *  - 마진 = 그 예약에 걸린 모든 업체의 수금예정(credit) 합 − 지급예정(debit) 합
     *  - 상품(p_code)별 집계: 예약건수·인원·수금·지급·마진·인원당 마진 → 상품 클릭 시 예약별
     *  - 항공발권 행 제외(항공은 별도 보고서), READY 제외
     */
    $fromYM = coopRptYM(coopRptParam("fromYM"), date("Y-m", strtotime("-2 months")));
    $toYM   = coopRptYM(coopRptParam("toYM"), date("Y-m"));
    $basedate = coopRptParam("basedate", "1");
    $detP   = coopRptParam("detP");
    $dcol  = coopRptDateCol($basedate);
    $bw    = coopRptBaseWhere() . " AND b.rev_status!='READY' ";
    $noAir = " AND a.p_memo!='항공발권' ";   // rand_company(a) 를 조인한 쿼리에만 붙임
    $f = mysql_real_escape_string($fromYM)."-01"; $t = date("Y-m-d", strtotime(mysql_real_escape_string($toYM)."-01 +1 month"));

    $byProd = array(); $tot = array('cnt'=>0,'pcnt'=>0,'c'=>0,'d'=>0);
    $rst = mysql_query("SELECT b.p_code, MIN(b.p_name) p_name, COUNT(DISTINCT b.reserveCode) cnt,
                               SUM(CASE WHEN a.money_type='credit' THEN a.amt ELSE 0 END) c, SUM(CASE WHEN a.money_type='debit' THEN a.amt ELSE 0 END) d
                        FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                        WHERE $bw $noAir AND $dcol >= '$f' AND $dcol < '$t' GROUP BY b.p_code", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $byProd[$r['p_code']] = $r + array('pcnt'=>0);
    // 인원은 예약 단위로 (업체 행 수만큼 중복되지 않게)
    $rst = mysql_query("SELECT b.p_code, SUM(b.p_cnt) pc FROM reserve_info b
                        WHERE $bw AND $dcol >= '$f' AND $dcol < '$t' AND EXISTS (SELECT 1 FROM rand_company a WHERE a.reserveCode=b.reserveCode AND a.p_memo!='항공발권')
                        GROUP BY b.p_code", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) if (isset($byProd[$r['p_code']])) $byProd[$r['p_code']]['pcnt'] = $r['pc'];
    foreach ($byProd as $v) { $tot['cnt'] += $v['cnt']; $tot['pcnt'] += $v['pcnt']; $tot['c'] += $v['c']; $tot['d'] += $v['d']; }
    uasort($byProd, function($a,$b){ return ($b['c']-$b['d']) <=> ($a['c']-$a['d']); });

    $det = array();
    if ($detP != "") {
        $rst = mysql_query("SELECT b.reserveCode, b.stDate, b.p_cnt, b.userid,
                                   SUM(CASE WHEN a.money_type='credit' THEN a.amt ELSE 0 END) c, SUM(CASE WHEN a.money_type='debit' THEN a.amt ELSE 0 END) d,
                                   GROUP_CONCAT(DISTINCT a.part_id ORDER BY a.part_id SEPARATOR ', ') comps
                            FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                            WHERE $bw $noAir AND $dcol >= '$f' AND $dcol < '$t' AND b.p_code='".mysql_real_escape_string($detP)."'
                            GROUP BY b.reserveCode ORDER BY b.stDate", $dbConn);
        while ($rst && ($r = mysql_fetch_assoc($rst))) $det[] = $r;
    }

    $title = "상품별 업체 마진 $fromYM ~ $toYM (".($basedate=="2"?"판매월":"출발월")." 기준)";
    if (coopRptParam("excel") == "1") {
        $rows = array();
        if ($det) { foreach ($det as $r) $rows[] = array($r['reserveCode'], $r['stDate'], $r['p_cnt'], $r['comps'], round($r['c'],2), round($r['d'],2), round($r['c']-$r['d'],2), $r['userid']);
            coopRptExcel("margin_{$detP}_{$fromYM}_{$toYM}.xlsx", "예약별 마진 $detP", array('예약번호','출발일','인원','업체','수금예정','지급예정','마진','접수자'), $rows, array(2,4,5,6)); }
        foreach ($byProd as $pc => $v) $rows[] = array($pc, $v['p_name'], $v['cnt'], $v['pcnt'], round($v['c'],2), round($v['d'],2), round($v['c']-$v['d'],2), $v['pcnt'] ? round(($v['c']-$v['d'])/$v['pcnt'],2) : '');
        $rows[] = array('합계', '', $tot['cnt'], $tot['pcnt'], round($tot['c'],2), round($tot['d'],2), round($tot['c']-$tot['d'],2), $tot['pcnt'] ? round(($tot['c']-$tot['d'])/$tot['pcnt'],2) : '');
        coopRptExcel("margin_{$fromYM}_{$toYM}.xlsx", $title, array('상품코드','상품명','예약건수','인원','수금예정','지급예정','마진','인원당 마진'), $rows, array(2,3,4,5,6,7));
    }
    coopRptHead("상품별 업체 마진");
?>
<form method="post" class="rpt-form">
<input type="hidden" name="detP" value="<?=htmlspecialchars($detP)?>">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader"><select name="basedate" class="form-control"><option value="1" <?=$basedate!="2"?"selected":""?>>출발 기준월</option><option value="2" <?=$basedate=="2"?"selected":""?>>판매 기준월</option></select></td>
  <td colspan="14"><div class="row"><div class="col-sm-2"><input type="text" name="fromYM" class="form-control ym" value="<?=$fromYM?>" autocomplete="off"></div><div class="col-sm-1 text-center">~</div><div class="col-sm-2"><input type="text" name="toYM" class="form-control ym" value="<?=$toYM?>" autocomplete="off"></div></div></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<div class="row"><div class="col-sm-<?=$det?'6':'12'?>">
<table class="table table-bordered table-condensed rpt-table">
 <thead><tr><th>상품</th><th>예약</th><th>인원</th><th>수금예정</th><th>지급예정</th><th>마진</th><th>인원당</th></tr></thead><tbody>
 <?php foreach ($byProd as $pc => $v) { $m = $v['c']-$v['d']; ?>
  <tr <?=$pc==$detP?"style='background:#D4EFDF'":""?>><td><a href="?division=5&pdx=4&sub=40&fromYM=<?=$fromYM?>&toYM=<?=$toYM?>&basedate=<?=$basedate?>&detP=<?=urlencode($pc)?>"><?=htmlspecialchars($pc)?></a><br><small><?=strip_tags($v['p_name'])?></small></td><td class="num"><?=$v['cnt']?></td><td class="num"><?=$v['pcnt']?></td><?=coopRptNumTd($v['c'])?><?=coopRptNumTd($v['d'])?><?=coopRptNumTd($m,false)?><?=coopRptNumTd($v['pcnt'] ? $m/$v['pcnt'] : 0)?></tr>
 <?php } ?>
 </tbody><tfoot><tr class="total"><td>합계 (<?=count($byProd)?>개 상품)</td><td class="num"><?=$tot['cnt']?></td><td class="num"><?=$tot['pcnt']?></td><?=coopRptNumTd($tot['c'],false)?><?=coopRptNumTd($tot['d'],false)?><?=coopRptNumTd($tot['c']-$tot['d'],false)?><?=coopRptNumTd($tot['pcnt'] ? ($tot['c']-$tot['d'])/$tot['pcnt'] : 0)?></tr></tfoot>
</table></div>
<?php if ($det) { ?>
<div class="col-sm-6"><table class="table table-bordered table-condensed rpt-table" style="font-size:11px">
 <caption><b><?=htmlspecialchars($detP)?> 예약별</b> (<?=count($det)?>건)</caption>
 <thead><tr><th>예약번호</th><th>출발일</th><th>인원</th><th>업체</th><th>수금</th><th>지급</th><th>마진</th></tr></thead><tbody>
 <?php foreach ($det as $r) { ?><tr><td><a href="base_reservation_m.php?estimateCode=<?=$r['reserveCode']?>&division=3&pdx=2&sub=15" target="_blank"><?=$r['reserveCode']?></a></td><td><?=$r['stDate']?></td><td class="num"><?=$r['p_cnt']?></td><td><?=$r['comps']?></td><?=coopRptNumTd($r['c'])?><?=coopRptNumTd($r['d'])?><?=coopRptNumTd($r['c']-$r['d'],false)?></tr><?php } ?>
 </tbody></table></div>
<?php } ?>
</div>
<p class="text-muted" style="font-size:11px">마진 = 업체 수금예정 − 지급예정 (업체 거래 기준이며 고객 판매가는 포함하지 않음). 항공발권 행 제외.</p>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
<script>$(function(){ $('.ym').datepicker({format:"yyyy-mm",viewMode:"months",minViewMode:"months",autoclose:true}); });</script>
</body></html>
