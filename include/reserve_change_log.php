<?php
// 예약 변경 이력
// 예약 저장 전/후 스냅샷을 비교해 바뀐 항목만 logs/data_change/reserve_change/YYYY-MM.jsonl 에 남긴다.
// 기록: inc_insert_reserve1.php / 조회 화면: reserve_change_log.php
// ponytail: 월별 파일 전체 스캔으로 조회. 파일이 커져 조회가 느려지면 DB 테이블로 옮길 것.

// 서버의 logs/ 는 웹 쓰기 권한이 없어 폴더를 못 만든다 → 이미 쓰기 되는 data_change 아래에 둔다.
// (data_change 의 .htaccess/.gitignore 보호를 그대로 받고, 6개월 purge 는 YYYY-MM-DD.jsonl 만 지우므로 이 파일들은 남는다)
if (!defined('RESERVE_CHANGE_LOG_DIR')) {
    define('RESERVE_CHANGE_LOG_DIR', dirname(__DIR__) . '/logs/data_change/reserve_change');
}

if (!function_exists('rcl_main_fields')) {
    // 컬럼 => array(구분, 항목명, 형식)
    function rcl_main_fields()
    {
        $f = array(
            'rev_status' => array('상태', '예약상태', 'rev'),
            'payment_st' => array('상태', '결제상태', 'pay'),
            'stDate'     => array('기본정보', '여행시작일', 'date'),
            'edDate'     => array('기본정보', '여행종료일', 'date'),
            'p_cnt'      => array('기본정보', '여행인원', 'num'),
            'room_cnt'   => array('기본정보', '방갯수', 'num'),
            's_area'     => array('기본정보', '예약지역', 'code'),
            'r_path'     => array('기본정보', '예약경로', 'code'),
            'hopt'       => array('기본정보', '숙박선택', 'hopt'),
            'vopt'       => array('기본정보', '뷰선택', 'vopt'),
            'book_pri'   => array('예약자', '예약자명', ''),
            'book_phone' => array('예약자', '전화번호', ''),
            'book_email' => array('예약자', '이메일', ''),
            'rand_id'    => array('예약자', '업체', 'member'),
            'last_sale'  => array('금액', '판매가', 'money'),
            'last_add'   => array('금액', '추가금액', 'money'),
            'last_dis'   => array('금액', '할인금액', 'money'),
            'last_total' => array('금액', '총금액', 'money'),
            'last_bal'   => array('금액', '발란스', 'money'),
            'pay_memo'   => array('금액', '결제메모', ''),
        );
        foreach (array('', '2') as $n) {
            $f["air_arcity$n"]      = array('픽업·샌딩', "픽업$n 도착도시", '');
            $f["air_arriveDate$n"]  = array('픽업·샌딩', "픽업$n 도착일", 'date');
            $f["air_arrivetime$n"]  = array('픽업·샌딩', "픽업$n 도착시간", '');
            $f["air_arriveNm$n"]    = array('픽업·샌딩', "픽업$n 항공사/편명", '');
            $f["air_arriveMemo$n"]  = array('픽업·샌딩', "픽업$n 메모", '');
            $f["air_stcity$n"]      = array('픽업·샌딩', "샌딩$n 출발도시", '');
            $f["air_stdate$n"]      = array('픽업·샌딩', "샌딩$n 출발일", 'date');
            $f["air_sttime$n"]      = array('픽업·샌딩', "샌딩$n 출발시간", '');
            $f["air_stNm$n"]        = array('픽업·샌딩', "샌딩$n 항공사/편명", '');
            $f["air_stMemo$n"]      = array('픽업·샌딩', "샌딩$n 메모", '');
        }
        $f['progress']   = array('메모', '진행사항', 'html');
        $f['c_progress'] = array('메모', '고객/업체요청사항', 'html');
        $f['sprogress']  = array('메모', '안내메일주의사항', 'html');
        return $f;
    }

    function rcl_traveler_fields()
    {
        return array(
            'traveler_nm'    => array('이름', ''),
            'traveler_enm'   => array('영문이름', ''),
            'traveler_phone' => array('전화번호', ''),
            'traveler_email' => array('이메일', ''),
            'traveler_birth' => array('생년월일', 'date'),
            'pass_num'       => array('여권번호', ''),
            'pass_date'      => array('여권만료일', 'date'),
            'sextype'        => array('성별', ''),
            'traveler_room'  => array('객실번호', ''),
            'room_type'      => array('객실타입', ''),
            'pick_type'      => array('타입', ''),
            'pick_area'      => array('픽업지역', ''),
            'sale_price'     => array('판매가', 'money'),
            'add_pay'        => array('추가납부', 'money'),
            'dis_pay'        => array('할인', 'money'),
            'last_pay'       => array('총액', 'money'),
            'e_memo'         => array('메모', ''),
        );
    }

    // 비교용 정규화 (100 과 100.00, 0000-00-00 과 빈값 같은 가짜 변경을 없앤다)
    function rcl_norm($value, $type)
    {
        $value = trim((string)$value);
        if ($type === 'money') {
            return $value === '' ? '0.00' : number_format((float)str_replace(',', '', $value), 2, '.', '');
        }
        if ($type === 'num') {
            return (string)(int)$value;
        }
        if ($type === 'date') {
            return ($value === '0000-00-00' || $value === '0000-00-00 00:00:00') ? '' : $value;
        }
        if ($type === 'html') {
            $value = html_entity_decode(strip_tags(str_replace(array('<br>', '<br />', '<br/>', '</p>'), "\n", $value)), ENT_QUOTES, 'UTF-8');
            return trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', preg_replace('/\s*\n\s*/', "\n", $value)));
        }
        return $value;
    }

    // 화면 표시용 값 (코드 → 이름)
    function rcl_label($value, $type)
    {
        global $dbConn;
        if ($value === '') {
            return '';
        }
        $maps = array(
            'rev'  => array('READY' => '예약접수', 'ORDER' => '확정요청', 'DONE' => '예약확정', 'CANCEL' => '예약취소', 'WAIT' => '대기'),
            'pay'  => array('READY' => '미납', 'PPAY' => '부분완납', 'DONE' => '완납', 'OPAY' => '환불(초과납부)', 'GPAY' => '단체결제', 'CGPAY' => '단체결제'),
            'hopt' => array('usa' => '미국측 숙박', 'can' => '캐나다측 숙박', 'n' => '없음'),
            'vopt' => array('fview' => '폴뷰', 'nview' => '없음', 'n' => '없음'),
        );
        if (isset($maps[$type])) {
            return isset($maps[$type][$value]) ? $maps[$type][$value] : $value;
        }
        $v = addslashes($value);
        if ($type === 'code') {
            $rst = mysql_query("select comment from code_base where concat(lvcode1, lvcode2, lvcode3) = '$v' limit 1", $dbConn);
            $row = $rst ? mysql_fetch_assoc($rst) : null;
            return $row ? $row['comment'] : $value;
        }
        if ($type === 'member') {
            $rst = mysql_query("select kor_name from member_list where userid = '$v' limit 1", $dbConn);
            $row = $rst ? mysql_fetch_assoc($rst) : null;
            return $row && $row['kor_name'] !== '' ? $row['kor_name'] : $value;
        }
        if ($type === 'money') {
            return '$' . number_format((float)$value, 2);
        }
        return $value;
    }

    function rcl_snapshot($code)
    {
        global $dbConn;
        $snap = array('main' => array(), 'items' => array(), 'travelers' => array());
        $code = addslashes(trim((string)$code));
        if ($code === '') {
            return $snap;
        }

        try {
            $rst = mysql_query("select * from reserve_info where reserveCode = '$code' && parent = 'MAIN' limit 1", $dbConn);
            if ($rst && ($row = mysql_fetch_assoc($rst))) {
                $snap['main'] = $row;
            }

            // 투어 구성(SUB): 같은 상품코드가 두 번 있으면 #2 로 구분
            $rst = mysql_query("select p_code, p_name, stDate from reserve_info where reserveCode = '$code' && parent = 'SUB' order by stDate, seq_no", $dbConn);
            while ($rst && ($row = mysql_fetch_assoc($rst))) {
                $key = $row['p_code'];
                for ($i = 2; isset($snap['items'][$key]); $i++) {
                    $key = $row['p_code'] . '#' . $i;
                }
                $name = trim(html_entity_decode(strip_tags($row['p_name']), ENT_QUOTES, 'UTF-8'));
                $snap['items'][$key] = $name . ' · ' . rcl_norm($row['stDate'], 'date');
            }

            $rst = mysql_query("select * from reserve_traveler where reserveCode = '$code' order by seqint, seq_no", $dbConn);
            while ($rst && ($row = mysql_fetch_assoc($rst))) {
                // 여권번호는 로그 파일에 뒤 4자리만 남긴다
                $pn = trim((string)$row['pass_num']);
                $row['pass_num'] = strlen($pn) > 4 ? str_repeat('*', strlen($pn) - 4) . substr($pn, -4) : $pn;
                $snap['travelers'][] = $row;
            }
        } catch (Throwable $e) {
            error_log('[reserve_change_log] snapshot failed: ' . $e->getMessage());
        }

        return $snap;
    }

    function rcl_diff($before, $after)
    {
        $changes = array();

        foreach (rcl_main_fields() as $col => $meta) {
            $b = rcl_norm(isset($before['main'][$col]) ? $before['main'][$col] : '', $meta[2]);
            $a = rcl_norm(isset($after['main'][$col]) ? $after['main'][$col] : '', $meta[2]);
            if ($b !== $a) {
                $changes[] = array('group' => $meta[0], 'field' => $col, 'label' => $meta[1], 'before' => rcl_label($b, $meta[2]), 'after' => rcl_label($a, $meta[2]));
            }
        }

        $keys = array_unique(array_merge(array_keys($before['items']), array_keys($after['items'])));
        foreach ($keys as $key) {
            $b = isset($before['items'][$key]) ? $before['items'][$key] : '';
            $a = isset($after['items'][$key]) ? $after['items'][$key] : '';
            if ($b !== $a) {
                $label = $b === '' ? '투어 추가' : ($a === '' ? '투어 삭제' : '투어 변경');
                $changes[] = array('group' => '투어 구성', 'field' => 'item', 'label' => $label . ' (' . $key . ')', 'before' => $b, 'after' => $a);
            }
        }

        $tFields = rcl_traveler_fields();
        $count = max(count($before['travelers']), count($after['travelers']));
        for ($i = 0; $i < $count; $i++) {
            $bt = isset($before['travelers'][$i]) ? $before['travelers'][$i] : null;
            $at = isset($after['travelers'][$i]) ? $after['travelers'][$i] : null;
            $who = ($i + 1) . '번 ' . trim($at ? $at['traveler_nm'] : $bt['traveler_nm']);

            if (!$bt || !$at) {
                $t = $bt ? $bt : $at;
                $summary = trim($t['traveler_nm'] . ' ' . $t['traveler_enm']) . ($t['traveler_phone'] !== '' ? ' / ' . $t['traveler_phone'] : '');
                $changes[] = array('group' => '여행자', 'field' => 'traveler', 'label' => $who . ($bt ? ' 삭제' : ' 추가'), 'before' => $bt ? $summary : '', 'after' => $at ? $summary : '');
                continue;
            }
            foreach ($tFields as $col => $meta) {
                $b = rcl_norm(isset($bt[$col]) ? $bt[$col] : '', $meta[1]);
                $a = rcl_norm(isset($at[$col]) ? $at[$col] : '', $meta[1]);
                if ($b !== $a) {
                    $changes[] = array('group' => '여행자', 'field' => 'traveler', 'label' => $who . ' · ' . $meta[0], 'before' => rcl_label($b, $meta[1]), 'after' => rcl_label($a, $meta[1]));
                }
            }
        }

        return $changes;
    }

    // $type: create(신규접수) / update(예약수정) / payment(결제) / refund(환불신청)
    function rcl_record($code, $before, $type, $note = '')
    {
        global $user_dbinfo;
        try {
            $after = rcl_snapshot($code);
            $changes = rcl_diff($before, $after);
            if (!$changes && $note === '' && $type !== 'create') {
                return;
            }

            $dir = RESERVE_CHANGE_LOG_DIR;
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (!is_dir($dir) || !is_writable($dir)) {
                error_log('[reserve_change_log] log directory is not writable: ' . $dir);
                return;
            }

            $main = $after['main'] ? $after['main'] : $before['main'];
            $entry = array(
                'ts'        => date('c'),
                'code'      => (string)$code,
                'grand'     => isset($main['grand_revNo']) ? $main['grand_revNo'] : '',
                'pricet'    => isset($main['pricet']) ? $main['pricet'] : '',
                'product'   => isset($main['p_name']) ? trim(html_entity_decode(strip_tags($main['p_name']), ENT_QUOTES, 'UTF-8')) : '',
                'booker'    => isset($main['book_pri']) ? $main['book_pri'] : '',
                'st_date'   => isset($main['stDate']) ? $main['stDate'] : '',
                'type'      => $type,
                'note'      => $note,
                'user_id'   => isset($user_dbinfo['userid']) ? $user_dbinfo['userid'] : '',
                'user_name' => isset($user_dbinfo['kor_name']) ? $user_dbinfo['kor_name'] : '',
                'ip'        => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '',
                'changes'   => $changes,
            );
            $flags = defined('JSON_UNESCAPED_UNICODE') ? JSON_UNESCAPED_UNICODE : 0;
            @file_put_contents($dir . '/' . date('Y-m') . '.jsonl', json_encode($entry, $flags) . "\n", FILE_APPEND | LOCK_EX);
        } catch (Throwable $e) {
            // 이력 기록 실패가 예약 저장을 막으면 안 된다
            error_log('[reserve_change_log] record failed: ' . $e->getMessage());
        }
    }

    // 최신순으로 읽는다. $filter: code, keyword, user_id, type, start, end(Y-m-d)
    function rcl_read($filter, $limit)
    {
        $files = glob(RESERVE_CHANGE_LOG_DIR . '/*.jsonl');
        if (!$files) {
            return array();
        }
        rsort($files);

        $out = array();
        foreach ($files as $file) {
            $month = basename($file, '.jsonl');
            if ($filter['start'] !== '' && $month < substr($filter['start'], 0, 7)) {
                break;
            }
            if ($filter['end'] !== '' && $month > substr($filter['end'], 0, 7)) {
                continue;
            }
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            for ($i = count($lines) - 1; $i >= 0; $i--) {
                if ($filter['code'] !== '' && strpos($lines[$i], $filter['code']) === false) {
                    continue;
                }
                $row = json_decode($lines[$i], true);
                if (!is_array($row)) {
                    continue;
                }
                $day = substr($row['ts'], 0, 10);
                if (($filter['start'] !== '' && $day < $filter['start']) || ($filter['end'] !== '' && $day > $filter['end'])) {
                    continue;
                }
                if ($filter['code'] !== '' && $row['code'] !== $filter['code'] && $row['grand'] !== $filter['code']) {
                    continue;
                }
                if ($filter['user_id'] !== '' && $row['user_id'] !== $filter['user_id']) {
                    continue;
                }
                if ($filter['type'] !== '' && $row['type'] !== $filter['type']) {
                    continue;
                }
                if ($filter['keyword'] !== '' && stripos($row['code'] . ' ' . $row['grand'] . ' ' . $row['booker'] . ' ' . $row['product'], $filter['keyword']) === false) {
                    continue;
                }
                $out[] = $row;
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }
        return $out;
    }
}
