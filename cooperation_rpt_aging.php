<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 15);

    /* 미정산 에이징
     *  - 대상: 업체금액 행 중 잔액(amt − |입금합|) 이 남은 것 (READY 또는 부분정산), CANCEL·가예약 제외
     *  - 출발일 기준 경과일 구간: 미도래 / 0~30 / 31~60 / 61~90 / 90+
     *  - 수금(받을 돈) / 지급(줄 돈) 분리, 업체별 소계
     */
    $type  = coopRptParam("type", "credit");   // credit | debit
    $area  = coopRptParam("company_area");
    $asof  = coopRptYMD(coopRptParam("asof"), date("Y-m-d"));
    $comps = coopRptCompanies($area);
    $bw    = coopRptBaseWhere() . " AND b.rev_status!='READY' ";
    $tEsc  = ($type == "debit") ? "debit" : "credit";

    // 행별 잔액: amt − |해당 행(seq_rand) 입금합|  (rand_pay 에 인덱스가 없어 행별 서브쿼리 대신 1회 집계 후 조인)
    $rst = mysql_query("SELECT a.part_id, a.reserveCode, a.seq_no, a.amt, b.stDate, b.p_name,
                               COALESCE(ABS(pp.s),0) paid, DATEDIFF('$asof', b.stDate) days
                        FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                        LEFT JOIN (SELECT seq_rand, SUM(payment) s FROM rand_pay WHERE seq_rand>1 GROUP BY seq_rand) pp ON pp.seq_rand=a.seq_no
                        WHERE $bw AND a.money_type='$tEsc' AND a.amt<>0 AND a.p_memo!='항공발권'
                        HAVING a.amt - paid > 0.005
                        ORDER BY a.part_id, b.stDate", $dbConn);
    $buckets = array('미도래','0~30일','31~60일','61~90일','90일 초과');
    $byComp = array(); $tot = array_fill(0, 6, 0); $detail = array();
    while ($rst && ($r = mysql_fetch_assoc($rst))) {
        if (!isset($comps[$r['part_id']])) continue;
        $bal = round($r['amt'] - $r['paid'], 2);
        $d = (int)$r['days'];
        $bi = ($d < 0) ? 0 : (($d <= 30) ? 1 : (($d <= 60) ? 2 : (($d <= 90) ? 3 : 4)));
        if (!isset($byComp[$r['part_id']])) $byComp[$r['part_id']] = array_fill(0, 6, 0);
        $byComp[$r['part_id']][$bi] += $bal; $byComp[$r['part_id']][5] += $bal;
        $tot[$bi] += $bal; $tot[5] += $bal;
        $r['bal'] = $bal; $r['bucket'] = $buckets[$bi]; $detail[] = $r;
    }
    uasort($byComp, function($a,$b){ return $b[5] <=> $a[5]; });

    $title = ($type=="debit" ? "미지급" : "미수금")." 에이징 (기준일 $asof)";
    if (coopRptParam("excel") == "1") {
        $rows = array();
        if (coopRptParam("excel_detail") == "1") {
            foreach ($detail as $r) $rows[] = array($r['part_id'], $comps[$r['part_id']]['kor_name'], $r['reserveCode'], $r['stDate'], $r['p_name'], $r['amt'], $r['paid'], $r['bal'], $r['days'], $r['bucket']);
            coopRptExcel("aging_detail_{$type}_$asof.xlsx", $title." 상세", array('업체코드','업체명','예약번호','출발일','상품명','금액','기결제','잔액','경과일','구간'), $rows, array(5,6,7,8));
        }
        foreach ($byComp as $pid => $v) $rows[] = array_merge(array($pid, $comps[$pid]['kor_name']), array_map(function($x){return round($x,2);}, $v));
        $rows[] = array_merge(array('', '합계'), array_map(function($x){return round($x,2);}, $tot));
        coopRptExcel("aging_{$type}_$asof.xlsx", $title, array_merge(array('업체코드','업체명'), $buckets, array('합계')), $rows, array(2,3,4,5,6,7));
    }

    coopRptHead("미정산 에이징");
?>
<form method="post" class="rpt-form">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody> 
 <tr>
  <td colspan="2" class="active text-center formHeader">구분</td>
  <td colspan="3"><select name="type" class="form-control"><option value="credit" <?=$type!="debit"?"selected":""?>>미수금 (받을 돈)</option><option value="debit" <?=$type=="debit"?"selected":""?>>미지급 (줄 돈)</option></select></td>
  <td colspan="2" class="active text-center formHeader">기준일</td>
  <td colspan="3"><input type="date" name="asof" class="form-control" value="<?=$asof?>"></td>
  <td colspan="2" class="active text-center formHeader">지역</td>
  <td colspan="4"><select name="company_area" class="form-control"><option value="">전체</option><?=printBaseCode4_without('A01', $area)?></select></td>
 </tr>
 <tr><?=coopRptBtnRow("<button type='submit' name='excel' value='1' class='btn btn-default btn-sm' onclick=\"$(this).after('<input type=hidden name=excel_detail value=1>')\">엑셀(예약별 )</button>")?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<table class="table table-bordered table-condensed rpt-table" id="agingTable">
 <thead><tr><th>업체</th><?php foreach ($buckets as $b) echo "<th>$b</th>"; ?><th>합계</th></tr></thead>상세 
 <tbody>
 <?php foreach ($byComp as $pid => $v) { ?>
  <tr><td><a href="cooperation_cal_list2.php?division=6&pdx=4&sub=10&rand_id=<?=$pid?>&stm=<?=date('Y-m', strtotime('-3 months'))?>&EndYMD=<?=date('Y-m', strtotime('+3 months'))?>&flag=1" target="_blank"><?=$pid?></a><br><b><?=htmlspecialchars($comps[$pid]['kor_name'])?></b></td>
   <?php for ($i=0;$i<6;$i++) echo coopRptNumTd($v[$i]); ?></tr>
 <?php } ?>
 </tbody>
 <tfoot><tr class="total"><td>합계 (<?=count($byComp)?>개 업체, <?=count($detail)?>건)</td><?php for ($i=0;$i<6;$i++) echo coopRptNumTd($tot[$i], false); ?></tr></tfoot>
</table>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
</body></html>
