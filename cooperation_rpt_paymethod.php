<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 25);

    /* 결제방법 × 은행 집계 (거래일 기준)
     *  - 월별 결제방법별 입금/지급 금액·건수, 은행별 소계
     *  - 항공시스템(airsys) 자동기록은 구분해서 표시
     */
    $fromYM = coopRptYM(coopRptParam("fromYM"), date("Y-m", strtotime("-5 months")));
    $toYM   = coopRptYM(coopRptParam("toYM"), date("Y-m"));
    $bw     = coopRptBaseWhere();
    $dcol   = "COALESCE(NULLIF(p.tr_date,'0000-00-00'), DATE(p.wdate))";
    $f = mysql_real_escape_string($fromYM)."-01"; $t = date("Y-m-d", strtotime(mysql_real_escape_string($toYM)."-01 +1 month"));

    $ymList = coopRptMonthRange($fromYM, $toYM);
    $byMethod = array(); $byBank = array(); $monthTot = array();
    $rst = mysql_query("SELECT DATE_FORMAT($dcol,'%Y-%m') ym, p.pay_method, p.tr_bank,
                               SUM(CASE WHEN p.payment>0 THEN p.payment ELSE 0 END) inflow,
                               SUM(CASE WHEN p.payment<0 THEN -p.payment ELSE 0 END) outflow, COUNT(*) n
                        FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode
                        WHERE $bw AND p.payment<>0 AND $dcol >= '$f' AND $dcol < '$t'
                        GROUP BY ym, p.pay_method, p.tr_bank", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) {
        $net = $r['inflow'] - $r['outflow'];
        $byMethod[$r['pay_method']][$r['ym']]['amt'] = (isset($byMethod[$r['pay_method']][$r['ym']]['amt']) ? $byMethod[$r['pay_method']][$r['ym']]['amt'] : 0) + $net;
        $byMethod[$r['pay_method']][$r['ym']]['n']   = (isset($byMethod[$r['pay_method']][$r['ym']]['n']) ? $byMethod[$r['pay_method']][$r['ym']]['n'] : 0) + $r['n'];
        $byBank[$r['tr_bank']][$r['ym']]['amt'] = (isset($byBank[$r['tr_bank']][$r['ym']]['amt']) ? $byBank[$r['tr_bank']][$r['ym']]['amt'] : 0) + $net;
        $byBank[$r['tr_bank']][$r['ym']]['n']   = (isset($byBank[$r['tr_bank']][$r['ym']]['n']) ? $byBank[$r['tr_bank']][$r['ym']]['n'] : 0) + $r['n'];
        $monthTot[$r['ym']] = (isset($monthTot[$r['ym']]) ? $monthTot[$r['ym']] : 0) + $net;
    }
    ksort($byMethod); ksort($byBank);

    $title = "결제방법·은행별 집계 $fromYM ~ $toYM (순액 = 입금 − 지급)";
    function pmRows($map, $ymList, $labelFn) {
        $rows = array();
        foreach ($map as $k => $v) { $row = array($labelFn($k)); $s = 0; $n = 0;
            foreach ($ymList as $ym) { $a = isset($v[$ym]) ? $v[$ym]['amt'] : 0; $s += $a; $n += isset($v[$ym]) ? $v[$ym]['n'] : 0; $row[] = round($a,2); }
            $row[] = round($s,2); $row[] = $n; $rows[] = $row; }
        return $rows;
    }
    if (coopRptParam("excel") == "1") {
        $hdr = array_merge(array('구분'), $ymList, array('합계','건수'));
        $rows = array_merge(array(array('[결제방법]')), pmRows($byMethod, $ymList, 'coopRptPayMethodLabel'), array(array('[은행]')), pmRows($byBank, $ymList, 'coopRptBankLabel'));
        coopRptExcel("paymethod_{$fromYM}_{$toYM}.xlsx", $title, $hdr, $rows, range(1, count($ymList)+2));
    }
    function pmTable($cap, $map, $ymList, $labelFn, $monthTot) {
        echo "<table class='table table-bordered table-condensed rpt-table'><caption><b>$cap</b></caption><thead><tr><th>구분</th>"; foreach ($ymList as $ym) echo "<th>$ym</th>"; echo "<th>합계</th><th>건수</th></tr></thead><tbody>";
        foreach (pmRows($map, $ymList, $labelFn) as $row) { echo "<tr><td>".htmlspecialchars($row[0])."</td>"; for ($i=1;$i<count($row)-1;$i++) echo coopRptNumTd($row[$i]); echo "<td class='num'>".end($row)."</td></tr>"; }
        echo "<tr class='total'><td>합계</td>"; $s=0; foreach ($ymList as $ym) { $a = isset($monthTot[$ym]) ? $monthTot[$ym] : 0; $s += $a; echo coopRptNumTd($a); } echo coopRptNumTd($s,false)."<td></td></tr></tbody></table>";
    }
    coopRptHead("결제방법·은행별 집계");
?>
<form method="post" class="rpt-form">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader">기간(거래일)</td>
  <td colspan="14"><div class="row"><div class="col-sm-2"><input type="text" name="fromYM" class="form-control ym" value="<?=$fromYM?>" autocomplete="off"></div><div class="col-sm-1 text-center">~</div><div class="col-sm-2"><input type="text" name="toYM" class="form-control ym" value="<?=$toYM?>" autocomplete="off"></div></div></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<?php pmTable("결제방법별", $byMethod, $ymList, 'coopRptPayMethodLabel', $monthTot); pmTable("거래은행별", $byBank, $ymList, 'coopRptBankLabel', $monthTot); ?>
<p class="text-muted" style="font-size:11px">결제방법·은행이 비어 있는 행은 일괄정산 시 선택하지 않았거나 옛 기록입니다. "항공시스템"은 발권 저장 시 자동 기록된 항목입니다.</p>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
<script>$(function(){ $('.ym').datepicker({format:"yyyy-mm",viewMode:"months",minViewMode:"months",autoclose:true}); });</script>
</body></html>
