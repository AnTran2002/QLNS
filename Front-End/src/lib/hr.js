/**
 * Gom nhân viên theo cột users.department.
 * `statuses` lấy từ ENUM users.status (useMeta); bỏ trống → dùng các trạng thái có trong dữ liệu.
 */
export function groupByDepartment(employees = [], statuses) {
  const statusList = statuses?.length ? statuses : [...new Set(employees.map((e) => e.status).filter(Boolean))];
  const map = new Map();
  for (const e of employees) {
    const key = e.department || "Chưa phân phòng";
    if (!map.has(key)) map.set(key, []);
    map.get(key).push(e);
  }
  return [...map.entries()]
    .map(([name, members]) => ({
      name,
      members,
      payroll: members.reduce((s, m) => s + m.base_salary + m.allowance, 0),
      byStatus: Object.fromEntries(statusList.map((s) => [s, members.filter((m) => m.status === s).length])),
    }))
    .sort((a, b) => b.members.length - a.members.length || a.name.localeCompare(b.name, "vi"));
}

const SCHEDULE_KEYS = ["sunday", "monday", "tuesday", "wednesday", "thursday", "friday", "saturday"];
const TIMED_ATTENDANCE_STATUSES = new Set(["PRESENT", "LATE", "REMOTE"]);

/** Khớp AttendanceDayPolicy::countsAsWorked: đi làm cần cả giờ vào và giờ ra; công tác tính công không cần giờ. */
function countsAsWorked(record) {
  if (record?.status === "BUSINESS_TRIP") return true;
  if (!TIMED_ATTENDANCE_STATUSES.has(record?.status)) return false;
  return Boolean(record.check_in) && Boolean(record.check_out);
}

/** "08:30 - 17:30" → { end: 17*60+30 } (phút trong ngày); null nếu là ngày nghỉ */
/** Ngày nghỉ lễ từ meta.holidays → { 'YYYY-MM-DD': tên }. */
export function holidayMap(list = []) {
  return Object.fromEntries((list ?? []).map((h) => [String(h.holiday_date).slice(0, 10), h.name]));
}

function parseShift(value) {
  const times = String(value ?? "").match(/\d{1,2}:\d{2}/g);
  if (!times || times.length < 2) return null;
  const [h, m] = times[1].split(":").map(Number);
  return { end: h * 60 + m };
}

/**
 * Lương tạm tính của tháng hiện tại theo ngày chấm công thực tế (tính đến thời điểm `now`).
 * Công thức khớp PayrollEngine: (lương cơ bản / công chuẩn) × ngày công; phụ cấp chia theo cùng tỉ lệ.
 */
export function monthToDateEarnings({ contract, schedule = {}, period, attendanceRecords = [], joinedAt, holidays = {}, now = new Date() }) {
  const year = now.getFullYear();
  const month = now.getMonth();
  const monthYear = `${year}-${String(month + 1).padStart(2, "0")}`;
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const today = `${monthYear}-${String(now.getDate()).padStart(2, "0")}`;
  const joined = joinedAt ? String(joinedAt).slice(0, 10) : null;

  let workDaysInMonth = 0;
  for (let d = 1; d <= daysInMonth; d++) {
    const date = new Date(year, month, d);
    // Ngày nghỉ lễ không tính vào công chuẩn (BLLĐ Điều 112).
    if (holidays[`${monthYear}-${String(d).padStart(2, "0")}`]) continue;
    const shift = parseShift(schedule[SCHEDULE_KEYS[date.getDay()]]);
    if (!shift) continue;
    workDaysInMonth += 1;
  }

  const workedDates = new Set();
  for (const record of attendanceRecords) {
    if (!countsAsWorked(record)) continue;
    const workDate = String(record.work_date ?? "").slice(0, 10);
    if (!workDate.startsWith(`${monthYear}-`) || workDate > today || (joined && workDate < joined)) continue;
    workedDates.add(workDate);
  }
  const workedDays = workedDates.size;
  const standardDays = period?.month_year === monthYear && Number(period.standard_days) > 0 ? Number(period.standard_days) : workDaysInMonth;
  const base = Number(contract?.base_salary) || 0;
  const allowance = Number(contract?.allowance) || 0;
  const dailyRate = standardDays > 0 ? (base + allowance) / standardDays : 0;
  const days = Math.min(workedDays, standardDays);

  return { monthYear, workedDays: days, standardDays, dailyRate, earned: dailyRate * days };
}
