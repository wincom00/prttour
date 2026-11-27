<?php
/* =========================================================
 * 업체정산 보고서 공통 (cooperation_rpt_*.php 에서 include)
 *  - 인증/메뉴권한, 기간 파라미터, 공통 WHERE, 엑셀 출력
 *  - 집계 기준은 cooperation_cal_list1/2 와 동일:
 *      reserve_info(parent=MAIN) 조인, CANCEL 제외, PICKUP/SENDING 제외, READY(가예약) 는 별도
 *  - 행별 함수호출 금지 (rand_pay·reserve_traveler 인덱스 없음) → GROUP BY 쿼리로 맵 생성 후 루프
 * ========================================================= */

function coopRptAuth($division, $pdx, $sub) {
    if ($_COOKIE['MEMLOGIN_ADMIN_PURUN'] == "") {
        echo "<meta http-equiv='refresh' content='0; url=./login.php'>";
        exit;
    }
    if (!hasMenuAccess($division, $pdx, $sub)) {
        Misc::jvAlert("권한이 있는 메뉴가 아닙니다. 확인후 사용하세요.!!","");
        echo "<meta http-equiv='refresh' content='0; url=index.php'>";
        exit;
    }
}

// 요청 파라미터 (GET/POST 공통, extract 오염 피하려고 직접 읽음)
function coopRptParam($name, $default = "") {
    if (isset($_POST[$name])) return trim($_POST[$name]);
    if (isset($_GET[$name]))  return trim($_GET[$name]);
    return $default;
}

// 'YYYY-MM' 검증, 기본값은 이번 달
function coopRptYM($v, $default = null) {
    if ($default === null) $default = date("Y-m");
    return preg_match('/^\d{4}-\d{2}$/', $v) ? $v : $default;
}
// 'YYYY-MM-DD' 검증
function coopRptYMD($v, $default) {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $default;
}

// 기준일 컬럼: basedate 1=출발월(stDate) 2=판매월(revDate)
function coopRptDateCol($basedate) {
    return ($basedate == "2") ? "b.revDate" : "b.stDate";
}

// 공통 WHERE (alias b = reserve_info)
function coopRptBaseWhere() {
    return " b.parent='MAIN' AND b.rev_status!='CANCEL' AND b.p_code NOT IN ('PICKUP','SENDING') ";
}

// 업체 목록 [userid => row]  (division=comp, del_yn=N)
function coopRptCompanies($area = "") {
    global $dbConn;
    $w = ($area != "") ? " AND company_area='".mysql_real_escape_string($area)."'" : "";
    $out = array();
    $rst = mysql_query("SELECT userid, kor_name, company_area, a_color FROM member_list
                         WHERE division='comp' AND del_yn='N' $w ORDER BY company_area, kor_name", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $out[$r['userid']] = $r;
    return $out;
}

// 직원 이름 맵 [userid => kor_name]
function coopRptStaffNames() {
    global $dbConn;
    $out = array();
    $rst = mysql_query("SELECT userid, kor_name FROM member_list WHERE division<>'comp'", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $out[$r['userid']] = $r['kor_name'];
    return $out;
}

// 지역코드 → 이름 (A01xx)
function coopRptAreaNames() {
    global $dbConn;
    $out = array();
    $rst = mysql_query("SELECT CONCAT(lvcode1,lvcode2,lvcode3) code, comment FROM code_base WHERE lvcode1='A01' AND lvcode2<>'00'", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $out[$r['code']] = $r['comment'];
    return $out;
}

function coopRptMoney($v, $blankZero = true) {
    $v = round((float)$v, 2);
    if ($blankZero && $v == 0) return "";
    return number_format($v, 2);
}

// 결제방법/은행 라벨 (list2 셀렉트와 동일)
function coopRptPayMethodLabel($m) {
    $map = array('check'=>'체크','cash'=>'현금','credit'=>'크레딧카드','wireko'=>'한국 계좌 송금','wireus'=>'미국 계좌 송금','airsys'=>'항공시스템');
    return isset($map[$m]) ? $map[$m] : ($m == "" ? "(미입력)" : $m);
}
function coopRptBankLabel($b) {
    $map = array('chase'=>'Chase Bank','pnc'=>'PNC Bank','capital'=>'Capital One','hana1'=>'(한국) 하나은행 원화','hana2'=>'(한국) 하나은행 다국적');
    return isset($map[$b]) ? $map[$b] : ($b == "" ? "(미입력)" : $b);
}

// 월 목록 'YYYY-MM' from..to (포함)
function coopRptMonthRange($fromYM, $toYM) {
    $out = array();
    list($y,$m) = explode("-", $fromYM);
    $t = mktime(0,0,0,(int)$m,1,(int)$y);
    $end = strtotime($toYM."-01");
    for ($i=0; $i<60 && $t <= $end; $i++) { $out[] = date("Y-m", $t); $t = strtotime("+1 month", $t); }
    return $out;
}

/* ---------- 엑셀 (PHPExcel 1.8, guide_cal_m_excel.php 와 동일 로더) ----------
 * $headers: 열 제목 배열, $rows: 2차원 배열, $title: 1행 제목
 * $numCols: 숫자 서식 적용할 열 인덱스 배열(0부터)
 */
function coopRptExcel($filename, $title, $headers, $rows, $numCols = array()) {
    if (!class_exists('PHPExcel')) {
        $base = dirname(__DIR__) . "/lib/PHPExcel/Classes/";
        if (file_exists($base."PHPExcel.php")) { require_once $base."PHPExcel.php"; require_once $base."PHPExcel/IOFactory.php"; }
    }
    if (!class_exists('PHPExcel')) {
        // 폴백: CSV
        header("Content-Type: text/csv; charset=UTF-8");
        header("Content-Disposition: attachment; filename=\"".preg_replace('/\.xlsx$/','.csv',$filename)."\"");
        echo "\xEF\xBB\xBF";
        $o = fopen("php://output","w");
        fputcsv($o, array($title)); fputcsv($o, $headers); foreach ($rows as $r) fputcsv($o, $r); fclose($o); exit;
    }
    $xl = new PHPExcel();
    $sh = $xl->getActiveSheet();
    $n = count($headers);
    $last = PHPExcel_Cell::stringFromColumnIndex($n-1);
    $sh->mergeCells("A1:{$last}1");
    $sh->setCellValue("A1", $title);
    $sh->getStyle("A1")->applyFromArray(array('font'=>array('bold'=>true,'size'=>14),'alignment'=>array('horizontal'=>PHPExcel_Style_Alignment::HORIZONTAL_CENTER)));
    $sh->fromArray($headers, null, "A3");
    $sh->getStyle("A3:{$last}3")->applyFromArray(array(
        'font'=>array('bold'=>true),
        'fill'=>array('type'=>PHPExcel_Style_Fill::FILL_SOLID,'color'=>array('rgb'=>'EEEEEE')),
        'borders'=>array('allborders'=>array('style'=>PHPExcel_Style_Border::BORDER_THIN)),
        'alignment'=>array('horizontal'=>PHPExcel_Style_Alignment::HORIZONTAL_CENTER)));
    $r = 4;
    foreach ($rows as $row) {
        $c = 0;
        foreach ($row as $v) {
            $cell = PHPExcel_Cell::stringFromColumnIndex($c).$r;
            if (in_array($c, $numCols)) $sh->setCellValueExplicit($cell, (float)str_replace(',','',$v), PHPExcel_Cell_DataType::TYPE_NUMERIC);
            else $sh->setCellValueExplicit($cell, (string)$v, PHPExcel_Cell_DataType::TYPE_STRING);
            $c++;
        }
        $r++;
    }
    if ($r > 4) {
        $sh->getStyle("A4:{$last}".($r-1))->applyFromArray(array('borders'=>array('allborders'=>array('style'=>PHPExcel_Style_Border::BORDER_THIN))));
        foreach ($numCols as $c) $sh->getStyle(PHPExcel_Cell::stringFromColumnIndex($c)."4:".PHPExcel_Cell::stringFromColumnIndex($c).($r-1))->getNumberFormat()->setFormatCode('#,##0.00;[Red]-#,##0.00');
    }
    for ($c=0; $c<$n; $c++) $sh->getColumnDimension(PHPExcel_Cell::stringFromColumnIndex($c))->setAutoSize(true);
    $sh->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/','',$title),0,30));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Cache-Control: max-age=0');
    PHPExcel_IOFactory::createWriter($xl, 'Excel2007')->save('php://output');
    exit;
}

// 화면 공통: 상단 breadcrumb + 폼 시작
function coopRptHead($title) {
    echo "<link rel='stylesheet' type='text/css' href='lib/datatables.css'/>
<style>
 .rpt-table th { background:#eee; text-align:center; white-space:nowrap; }
 .rpt-table td.num { text-align:right; white-space:nowrap; }
 .rpt-table tr.subtotal td { background:#f7f7f7; font-weight:bold; }
 .rpt-table tr.total td { background:#D4EFDF; font-weight:bold; }
 .rpt-neg { color:#c0392b; } .rpt-pos { color:#1f5fbf; }
 @media print { #sidebar, .breadCrumb, .rpt-form, .no-print, .dt-buttons { display:none !important; } }
</style>
<div id='contentwrapper' class='reservationDetailForm'><div class='main_content'>
 <div id='jCrumbs' class='breadCrumb module'><ul>
   <li><a href='/'><i class='glyphicon glyphicon-home'></i></a></li><li><a href='#'>MIS</a></li><li><a href='#'>업체정산분석</a></li><li>$title</li></ul></div>
 <div class='row'><div class='col-sm-12'>";
}
function coopRptFoot() {
    echo "</div></div></div></div>";
    // side_m.php 는 전역변수($division,$pdx,$sub,$user_dbinfo)를 쓰므로 함수 안이 아니라 각 페이지에서 직접 include 한다
}
function coopRptBtnRow($extraHtml = "") {
    return "<td colspan='16' class='text-center'>
              <button type='submit' class='btn btn-primary btn-sm'>검색</button>
              <button type='submit' name='excel' value='1' class='btn btn-default btn-sm'>엑셀</button>
              <button type='button' class='btn btn-default btn-sm' onclick='window.print()'>인쇄</button> $extraHtml</td>";
}
// 숫자 셀 (음수 빨강)
function coopRptNumTd($v, $blankZero = true, $extraClass = "") {
    $v = round((float)$v, 2);
    $cls = ($v < 0) ? "rpt-neg" : "";
    return "<td class='num $cls $extraClass'>".coopRptMoney($v, $blankZero)."</td>";
}
