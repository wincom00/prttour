/* =====================================================================
 * bs3-compat.js — Bootstrap 5.3 위에서 기존 Bootstrap 3 마크업·호출을 그대로 동작시키는 호환 레이어
 * 로드 순서: jQuery → /bootstrap5/js/bootstrap.bundle.min.js → 이 파일
 *  1) data-toggle / data-target / data-dismiss … → data-bs-* 로 복사 (원본 속성은 유지: 다른 플러그인이 씀)
 *  2) BS3 상태 클래스: .collapse.in / .fade.in → .show,  탭 li.active → a.active (BS5 는 a 에 active)
 *  3) BS3 는 data-parent·data-backdrop 을 "트리거"에서 읽었고 BS5 는 "대상"에서 읽음 → 대상에 복사
 *  4) $.fn.modal / tooltip … 을 로드 즉시 등록 (BS3 처럼 DOMContentLoaded 이전 인라인 호출 허용)
 *  5) body.modal-open 클래스 유지 (BS5 는 안 붙임, 테마 CSS 가 사용)
 * 새 코드는 data-bs-* 와 BS5 API 를 직접 쓴다.
 * ===================================================================== */
(function ($, bs) {
  'use strict';
  if (!$ || !bs) { return; }

  var ATTRS = ['toggle', 'target', 'dismiss', 'parent', 'placement', 'container', 'backdrop', 'keyboard',
    'trigger', 'html', 'content', 'title', 'delay', 'offset', 'spy', 'ride', 'slide', 'slide-to', 'interval'];
  var SEL = $.map(ATTRS, function (a) { return '[data-' + a + ']'; }).join(',');

  function alias(el) {
    if (!el || el.nodeType !== 1) { return; }
    for (var i = 0; i < ATTRS.length; i++) {
      var v = el.getAttribute('data-' + ATTRS[i]);
      if (v === null || el.hasAttribute('data-bs-' + ATTRS[i])) { continue; }
      if (ATTRS[i] === 'placement') { v = v.replace(/^auto\s+/, ''); }   // BS3 "auto right" → BS5 "right" (Popper 가 자동 flip)
      el.setAttribute('data-bs-' + ATTRS[i], v);
    }
  }

  function targetsOf(el) {
    var sel = el.getAttribute('data-target') || el.getAttribute('href') || '';
    if (!/^[#.]/.test(sel)) { return $(); }
    try { return $(sel); } catch (e) { return $(); }
  }

  // 트리거에만 있던 옵션을 대상 요소로 복사 (BS5 는 대상의 data-bs-* 만 읽음)
  // + 클릭 시점에 주변 BS3 상태 클래스 변환 (AJAX 로 나중에 들어온 마크업 대비, convert 는 여러 번 호출해도 안전)
  function prepareTrigger(el) {
    alias(el);
    var t = el.getAttribute('data-toggle');
    if (t === 'tab' || t === 'pill') {
      var $nav = $(el).closest('.nav');
      $nav.find('[data-toggle]').each(function () { alias(this); });   // BS5 Tab 은 data-bs-toggle 가진 형제만 인식
      convertState($nav);
      convertState(targetsOf(el).closest('.tab-content'));
      return;
    }
    if (t !== 'collapse' && t !== 'modal') { return; }
    convertState(targetsOf(el));
    if (t === 'collapse' && el.getAttribute('data-parent')) { convertState($(el.getAttribute('data-parent'))); }
    var copy = t === 'collapse' ? ['parent'] : ['backdrop', 'keyboard'];
    targetsOf(el).each(function () {
      alias(this);
      for (var i = 0; i < copy.length; i++) {
        var v = el.getAttribute('data-' + copy[i]);
        if (v !== null && !this.hasAttribute('data-bs-' + copy[i])) { this.setAttribute('data-bs-' + copy[i], v); }
      }
    });
  }

  function convertState($r) {
    $r.find('.collapse.in, .fade.in').addBack('.collapse.in, .fade.in').addClass('show').removeClass('in');
    $r.find('li.active > [data-toggle="tab"], li.active > [data-toggle="pill"]').addClass('active');
  }

  function convert(root) {
    var $r = $(root);
    $r.find(SEL).addBack(SEL).each(function () {
      if (this.hasAttribute('data-toggle')) { prepareTrigger(this); } else { alias(this); }
    });
    convertState($r);
  }

  // jQuery 플러그인: 호출 대상 요소의 BS3 data 속성을 먼저 변환한 뒤 BS5 jQueryInterface 로 위임
  var PLUGINS = { alert: 'Alert', button: 'Button', carousel: 'Carousel', collapse: 'Collapse', dropdown: 'Dropdown',
    modal: 'Modal', popover: 'Popover', scrollspy: 'ScrollSpy', tab: 'Tab', tooltip: 'Tooltip' };
  function installPlugins() {
    $.each(PLUGINS, function (name, cls) {
      var C = bs[cls];
      if (!C || !C.jQueryInterface) { return; }
      var fn = function () {
        this.each(function () { alias(this); });
        return C.jQueryInterface.apply(this, arguments);
      };
      fn.Constructor = C;
      $.fn[name] = fn;
    });
  }

  installPlugins();                                   // 즉시 (BS3 와 동일 타이밍)
  document.addEventListener('DOMContentLoaded', function () {
    installPlugins();                                 // BS5 가 DOMContentLoaded 에 $.fn 을 덮어쓰므로 다시 등록
    convert(document);                                // jQuery ready 콜백(비동기)보다 먼저 실행됨
  });

  // data-api 클릭: BS5 는 document 의 capture 단계 위임 핸들러로 처리 → 그보다 먼저 도는 window capture 에서 변환
  // (AJAX 로 추가된 마크업 대비. capture 단계는 jQuery 로 등록할 수 없어 addEventListener 사용)
  window.addEventListener('click', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('[data-toggle],[data-dismiss]') : null;
    if (el) { prepareTrigger(el); }
  }, true);

  $(document)
    .on('shown.bs.tab', function (e) {
      var $li = $(e.target).parent('li');
      if ($li.length) { $li.addClass('active').siblings('li').removeClass('active'); }
    })
    .on('show.bs.modal', function (e) {
      if ($(e.target).is('.modal')) { $(document.body).addClass('modal-open'); }
    })
    .on('hidden.bs.modal', function () {
      if (!$('.modal.show').length) { $(document.body).removeClass('modal-open'); }
    });

  window.bs3Compat = { convert: convert };            // AJAX 로 BS3 마크업(.collapse.in 등)을 넣은 뒤 필요하면 호출
})(window.jQuery, window.bootstrap);
