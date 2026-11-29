// Định dạng ngày giờ cho giao diện học sinh: luôn theo múi giờ Asia/Ho_Chi_Minh (không phụ thuộc múi giờ máy người xem),
// giờ 24h, tuần bắt đầu Thứ Hai, tên thứ tiếng Việt. Dùng chung cho trang chi tiết khóa và Thời khóa biểu.
const GsTime = (function () {
  'use strict';

  const TZ = 'Asia/Ho_Chi_Minh';
  const WEEKDAY_LONG = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
  const WEEKDAY_SHORT = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
  const WD_INDEX = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 };

  const fmt = new Intl.DateTimeFormat('en-GB', {
    timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', weekday: 'short', hourCycle: 'h23',
  });

  /** { y, m, d, hh, mm, wd (0=CN..6=T7), key: 'YYYY-MM-DD' } theo giờ Việt Nam; null nếu ngày không hợp lệ. */
  function parts(input) {
    const date = input instanceof Date ? input : new Date(input);
    if (!input || isNaN(date)) return null;
    const o = {};
    fmt.formatToParts(date).forEach((p) => { o[p.type] = p.value; });
    return {
      y: Number(o.year), m: Number(o.month), d: Number(o.day),
      hh: Number(o.hour), mm: Number(o.minute), wd: WD_INDEX[o.weekday],
      key: `${o.year}-${o.month}-${o.day}`,
    };
  }

  const pad = (n) => String(n).padStart(2, '0');
  const time = (iso) => { const p = parts(iso); return p ? `${pad(p.hh)}:${pad(p.mm)}` : '—'; };
  const dayKey = (iso) => { const p = parts(iso); return p ? p.key : ''; };
  const minutesOfDay = (iso) => { const p = parts(iso); return p ? p.hh * 60 + p.mm : 0; };
  const weekdayLong = (iso) => { const p = parts(iso); return p ? WEEKDAY_LONG[p.wd] : ''; };
  const weekdayShort = (iso) => { const p = parts(iso); return p ? WEEKDAY_SHORT[p.wd] : ''; };

  /** "dd/mm/yyyy" */
  function date(iso) { const p = parts(iso); return p ? `${pad(p.d)}/${pad(p.m)}/${p.y}` : '—'; }
  /** "dd/mm" */
  function dayMonth(iso) { const p = parts(iso); return p ? `${pad(p.d)}/${pad(p.m)}` : '—'; }
  /** "Thứ Năm, 21/11/2026" */
  function dateLong(iso) { const p = parts(iso); return p ? `${WEEKDAY_LONG[p.wd]}, ${pad(p.d)}/${pad(p.m)}/${p.y}` : '—'; }
  /** "19:30–21:30" */
  function range(startIso, endIso) { return `${time(startIso)}–${time(endIso)}`; }

  function todayKey() { return parts(new Date()).key; }

  /** Số ngày chênh lệch (theo lịch Việt Nam) giữa ngày của iso và hôm nay: 0 = hôm nay, 1 = ngày mai, -1 = hôm qua. */
  function dayDiff(iso) {
    const a = parts(iso); const b = parts(new Date());
    if (!a || !b) return null;
    return Math.round((Date.UTC(a.y, a.m - 1, a.d) - Date.UTC(b.y, b.m - 1, b.d)) / 86400000);
  }

  /** Nhãn đếm ngược: "Hôm nay · còn 3 giờ 20 phút", "Ngày mai", "Còn 5 ngày"; null nếu đã qua. */
  function countdown(iso) {
    const t = new Date(iso).getTime();
    if (!iso || isNaN(t)) return null;
    const diffMin = Math.round((t - Date.now()) / 60000);
    const days = dayDiff(iso);
    if (diffMin <= 0) return null;
    if (days === 0) {
      const h = Math.floor(diffMin / 60); const m = diffMin % 60;
      const left = h > 0 ? `${h} giờ${m ? ` ${m} phút` : ''}` : `${m} phút`;
      return { today: true, text: `Hôm nay · còn ${left}` };
    }
    if (days === 1) return { today: false, text: 'Ngày mai' };
    return { today: false, text: `Còn ${days} ngày` };
  }

  /** Ngày (YYYY-MM-DD) của Thứ Hai trong tuần chứa dateKey. */
  function mondayOf(dateKeyStr) {
    const [y, m, d] = dateKeyStr.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d));
    const back = (dt.getUTCDay() + 6) % 7;
    dt.setUTCDate(dt.getUTCDate() - back);
    return dt.toISOString().slice(0, 10);
  }

  function addDays(dateKeyStr, n) {
    const [y, m, d] = dateKeyStr.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d + n));
    return dt.toISOString().slice(0, 10);
  }

  return {
    TZ, WEEKDAY_LONG, WEEKDAY_SHORT, parts, time, dayKey, minutesOfDay, weekdayLong, weekdayShort,
    date, dayMonth, dateLong, range, todayKey, dayDiff, countdown, mondayOf, addDays,
  };
})();
