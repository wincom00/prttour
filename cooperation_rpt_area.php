<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 35);

    /* 업체 지역별 집계 (출발월/판매월 기준)
     *  - member_list.company_area (업체 소속 지역) 별 소계 → 지역 클릭 시 업체별 내역
     *  - 열: 건수 / 수금예정 / 지급예정 / 입금 / 잔액  (list1 과 같은 계산, READY 제외)
     */
    $fromYM = coopRptYM(coopRptParam("fromYM"), date("Y-m", strtotime("-2 months")));
    $toYM   = coopRptYM(coopRptParam("toYM"), date("Y-m"));
    $basedate = coopRptParam("basedate", "1");
    $detArea  = coopRptParam("detArea");
    $dcol  = coopRptDateCol($basedate);
    $bw    = coopRptBaseWhere() . " AND b.rev_status!='READY' ";
    $f = mysql_real_escape_string($fromYM)."-01"; $t = date("Y-m-d", strtotime(mysql_real_escape_string($toYM)."-01 +1 month"));
    $comps = coopRptCompanies(); $areaNm = coopRptAreaNames();

    $byComp = array();
    $rst = mysql_query("SELECT a.part_id, COUNT(DISTINCT a.reserveCode) cnt, SUM(CASE WHEN a.money_type='credit' THEN a.amt ELSE 0 END) c, SUM(CASE WHEN a.money_type='debit' THEN a.amt ELSE 0 END) d
                        FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                        WHERE $bw AND $dcol >= '$f' AND $dcol < '$t' GROUP BY a.part_id", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $byComp[$r['part_id']] = array('cnt'=>$r['cnt'],'c'=>$r['c'],'d'=>$r['d'],'pay'=>0);
    $rst = mysql_query("SELECT p.rand_id, SUM(p.payment) s FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode
                        WHERE $bw AND $dcol >= '$f' AND $dcol < '$t' GROUP BY p.rand_id", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) { if (!isset($byComp[$r['rand_id']])) $byComp[$r['rand_id']] = array('cnt'=>0,'c'=>0,'d'=>0,'pay'=>0); $byComp[$r['rand_id']]['pay'] = $r['s']; }

    $byArea = array(); $tot = array('cnt'=>0,'c'=>0,'d'=>0,'pay'=>0,'n'=>0);
    foreach ($byComp as $pid => $v) {
        $ar = isset($comps[$pid]) ? $comps[$pid]['company_area'] : '';
        if (!isset($byArea[$ar])) $byArea[$ar] = array('cnt'=>0,'c'=>0,'d'=>0,'pay'=>0,'n'=>0,'comps'=>array());
        foreach (array('cnt','c','d','pay') as $k) { $byArea[$ar][$k] += $v[$k]; $tot[$k] += $v[$k]; }
        $byArea[$ar]['n']++; $tot['n']++; $byArea[$ar]['comps'][$pid] = $v;
    }
    uasort($byArea, function($a,$b){ return ($b['c']+$b['d']) <=> ($a['c']+$a['d']); });
    $areaLabel = function($code) use ($areaNm) { return $code == '' ? '(지역 미지정)' : (isset($areaNm[$code]) ? $areaNm[$code] : $code); };

    $title = "업체 지역별 집계 $fromYM ~ $toYM (".($basedate=="2"?"판매월":"출발월")." 기준)";
    if (coopRptParam("excel") == "1") {
        $rows = array();
        foreach ($byArea as $ar => $v) { $rows[] = array($areaLabel($ar), '', $v['n'], $v['cnt'], round($v['c'],2), round($v['d'],2), round($v['pay'],2), round($v['c']-$v['d']-$v['pay'],2));
            foreach ($v['comps'] as $pid => $c) $rows[] = array('', $pid.' '.(isset($comps[$pid]) ? $comps[$pid]['kor_name'] : ''), '', $c['cnt'], round($c['c'],2), round($c['d'],2), round($c['pay'],2), round($c['c']-$c['d']-$c['pay'],2)); }
        $rows[] = array('합계', '', $tot['n'], $tot['cnt'], round($tot['c'],2), round($tot['d'],2), round($tot['pay'],2), round($tot['c']-$tot['d']-$tot['pay'],2));
        coopRptExcel("area_{$fromYM}_{$toYM}.xlsx", $title, array('지역','업체','업체수','예약건수','수금예정','지급예정','입금','잔액'), $rows, array(2,3,4,5,6,7));
    }
    coopRptHead("업체 지역별 집계");
?>
<form method="post" class="rpt-form">
<input type="hidden" name="detArea" value="<?=htmlspecialchars($detArea)?>">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader"><select name="basedate" class="form-control"><option value="1" <?=$basedate!="2"?"selected":""?>>출발 기준월</option><option value="2" <?=$basedate=="2"?"selected":""?>>판매 기준월</option></select></td>
  <td colspan="14"><div class="row"><div class="col-sm-2"><input type="text" name="fromYM" class="form-control ym" value="<?=$fromYM?>" autocomplete="off"></div><div class="col-sm-1 text-center">~</div><div class="col-sm-2"><input type="text" name="toYM" class="form-control ym" value="<?=$toYM?>" autocomplete="off"></div></div></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<table class="table table-bordered table-condensed rpt-table">
 <thead><tr><th>지역</th><th>업체수</th><th>예약건수</th><th>수금예정</th><th>지급예정</th><th>입금</th><th>잔액</th></tr></thead><tbody>
 <?php foreach ($byArea as $ar => $v) { ?>
  <tr class="<?=$ar==$detArea?'subtotal':''?>"><td><a href="?division=5&pdx=4&sub=35&fromYM=<?=$fromYM?>&toYM=<?=$toYM?>&basedate=<?=$basedate?>&detArea=<?=$ar?>"><?=htmlspecialchars($areaLabel($ar))?></a></td><td class="num"><?=$v['n']?></td><td class="num"><?=$v['cnt']?></td><?=coopRptNumTd($v['c'])?><?=coopRptNumTd($v['d'])?><?=coopRptNumTd($v['pay'])?><?=coopRptNumTd($v['c']-$v['d']-$v['pay'])?></tr>
  <?php if ($ar == $detArea) { uasort($v['comps'], function($a,$b){ return ($b['c']+$b['d']) <=> ($a['c']+$a['d']); }); foreach ($v['comps'] as $pid => $c) { ?>
   <tr style="font-size:11px"><td style="padding-left:30px"><a href="cooperation_cal_list2.php?division=6&pdx=4&sub=10&rand_id=<?=$pid?>&stm=<?=$fromYM?>&EndYMD=<?=$toYM?>&flag=<?=$basedate?>" target="_blank"><?=$pid?></a> <?=htmlspecialchars(isset($comps[$pid]) ? $comps[$pid]['kor_name'] : '')?></td><td></td><td class="num"><?=$c['cnt']?></td><?=coopRptNumTd($c['c'])?><?=coopRptNumTd($c['d'])?><?=coopRptNumTd($c['pay'])?><?=coopRptNumTd($c['c']-$c['d']-$c['pay'])?></tr>
  <?php } } } ?>
 </tbody><tfoot><tr class="total"><td>합계</td><td class="num"><?=$tot['n']?></td><td class="num"><?=$tot['cnt']?></td><?=coopRptNumTd($tot['c'],false)?><?=coopRptNumTd($tot['d'],false)?><?=coopRptNumTd($tot['pay'],false)?><?=coopRptNumTd($tot['c']-$tot['d']-$tot['pay'],false)?></tr></tfoot>
</table>
<p class="text-muted" style="font-size:11px">지역을 클릭하면 소속 업체별 내역이 펼쳐집니다. 잔액 = 수금예정 − 지급예정 − 입금 (업체별정산현황과 동일).</p>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
<script>$(function(){ $('.ym').datepicker({format:"yyyy-mm",viewMode:"months",minViewMode:"months",autoclose:true}); });</script>
</body></html>
