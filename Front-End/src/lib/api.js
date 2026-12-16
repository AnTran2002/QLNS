import axios from "axios";

/**
 * Lớp gọi API Back-End PHP.
 *
 * Back-End định tuyến bằng query `?action=...` (Back-End/routes/index.php) và trả JSON
 *   { success: boolean, data: any, message: string }
 * `callApi` trả về `data`, hoặc ném `ApiError` mang đúng `message` của Back-End.
 */
const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || "/api";

const http = axios.create({
  baseURL: API_BASE_URL,
  withCredentials: true, // gửi cookie phiên PHPSESSID
  headers: { Accept: "application/json" },
  timeout: 15000,
});

export class ApiError extends Error {
  constructor(message, status, details = null) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    /** `data` đi kèm lỗi (vd. danh sách dòng lỗi khi import Excel). */
    this.details = details;
  }
}

async function callApi(action, { method = "GET", data, params, timeout } = {}) {
  try {
    const res = await http.request({ url: "/", method, data, params: { action, ...params }, ...(timeout ? { timeout } : {}) });
    const body = res.data;
    if (!body || typeof body !== "object" || !("success" in body)) {
      throw new ApiError("Phản hồi từ Back-End không phải JSON hợp lệ. Kiểm tra BACKEND_URL trong .env.", res.status);
    }
    if (!body.success) throw new ApiError(body.message, res.status, body.data ?? null);
    return body.data;
  } catch (err) {
    if (err instanceof ApiError) throw err;
    if (err.response) {
      throw new ApiError(
        err.response.data?.message || `Yêu cầu thất bại (HTTP ${err.response.status}).`,
        err.response.status,
        err.response.data?.data ?? null,
      );
    }
    throw new ApiError("Không thể kết nối máy chủ. Hãy kiểm tra Back-End PHP đang chạy.", 0);
  }
}

/** Link tải phiếu lương HTML — chỉ kỳ LOCKED/PAID, gửi kèm cookie phiên vì cùng origin. */
export const payslipDownloadUrl = (periodId) =>
  `${API_BASE_URL.replace(/\/$/, "")}/?action=payroll/payslip/download&period_id=${encodeURIComponent(periodId)}`;

export const payrollExportUrl = (periodId) =>
  `${API_BASE_URL.replace(/\/$/, "")}/?action=payroll/export&period_id=${encodeURIComponent(periodId)}`;

/** URL tuyệt đối tới một action của Back-End (dùng cho link tải file — cùng origin nên gửi kèm cookie). */
export const apiFileUrl = (action, params = {}) => {
  const q = new URLSearchParams({ action, ...params });
  return `${API_BASE_URL.replace(/\/$/, "")}/?${q.toString()}`;
};

/** Tải file nhị phân (DOCX/PDF) qua API; lỗi JSON từ Back-End được đọc ra thành ApiError. */
async function downloadFile(action, params, fallbackName) {
  try {
    const res = await http.request({ url: "/", params: { action, ...params }, responseType: "blob", timeout: 30000 });
    const type = res.headers["content-type"] || "";
    if (type.includes("application/json")) {
      const body = JSON.parse(await res.data.text());
      throw new ApiError(body.message || "Không tải được file", res.status);
    }
    const disposition = res.headers["content-disposition"] || "";
    const match = disposition.match(/filename="?([^";]+)"?/i);
    const name = match ? decodeURIComponent(match[1]) : fallbackName;
    const url = URL.createObjectURL(res.data);
    const a = document.createElement("a");
    a.href = url;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    return name;
  } catch (err) {
    if (err instanceof ApiError) throw err;
    if (err.response?.data instanceof Blob) {
      try {
        const body = JSON.parse(await err.response.data.text());
        throw new ApiError(body.message || "Không tải được file", err.response.status);
      } catch (inner) {
        if (inner instanceof ApiError) throw inner;
      }
    }
    throw new ApiError(err.response ? `Không tải được file (HTTP ${err.response.status}).` : "Không thể kết nối máy chủ.", err.response?.status ?? 0);
  }
}

function multipart(fields) {
  const form = new FormData();
  for (const [k, v] of Object.entries(fields)) {
    if (v !== undefined && v !== null && v !== "") form.append(k, v instanceof Blob ? v : String(v));
  }
  return form;
}

/** Ép các trường số (Back-End có chỗ trả DECIMAL dạng chuỗi) về number. */
const MONEY_FIELDS = [
  "base_salary", "insurance_salary", "allowance", "dependents_count",
  "previous_base_salary", "previous_insurance_salary", "previous_allowance", "previous_dependents_count",
  "previous_actual_days", "previous_ot_hours", "previous_gross_salary", "previous_social_insurance",
  "previous_tax_deduction", "previous_personal_tax", "previous_net_salary",
  "gross_salary", "social_insurance", "tax_deduction", "personal_tax", "net_salary",
  "actual_days", "ot_hours", "standard_days",
  "items_count", "total_gross", "total_net",
];
function toNumbers(row) {
  if (!row || typeof row !== "object") return row;
  const out = { ...row };
  for (const key of MONEY_FIELDS) {
    if (key in out && out[key] !== null && out[key] !== "") out[key] = Number(out[key]);
  }
  return out;
}
const toNumberList = (rows) => (Array.isArray(rows) ? rows.map(toNumbers) : []);

/** Chỉ gửi các trường mà EmployeeController::validate() nhận. */
function employeePayload(e, includeContract = true) {
  const payload = {
    employee_code: e.employee_code,
    full_name: e.full_name,
    email: e.email,
    department: e.department,
    position: e.position,
    status: e.status,
    joined_at: e.joined_at,
  };
  if (includeContract) {
    payload.base_salary = Number(e.base_salary) || 0;
    payload.insurance_salary = Number(e.insurance_salary) || 0;
    payload.allowance = e.allowance;
    payload.dependents_count = Number(e.dependents_count) || 0;
  }
  if (e.password) payload.password = e.password;
  return payload;
}

export const api = {
  // ---- Xác thực (AuthController) ----
  login: (identifier, password) =>
    callApi("login", { method: "POST", data: { employee_code: identifier, password } }),
  me: async () => {
    const data = await callApi("me");
    return {
      ...data,
      contract: toNumbers(data.contract),
      payroll_history: toNumberList(data.payroll_history),
    };
  },
  logout: () => callApi("logout", { method: "POST" }),
  /** Đổi mật khẩu của chính mình; bắt buộc với tài khoản đang dùng mật khẩu tạm. */
  changePassword: (currentPassword, newPassword) =>
    callApi("auth/change-password", {
      method: "POST",
      data: { current_password: currentPassword, new_password: newPassword },
    }),

  // ---- Nhân viên (EMPLOYEE) ----
  employeeDashboard: () => callApi("employee/dashboard"),
  /** Chấm công theo ngày của tháng `YYYY-MM` (bỏ trống → tháng mới nhất có dữ liệu). */
  employeeAttendance: (month) =>
    callApi("employee/attendance", { params: month ? { month } : undefined }).then((d) => ({
      ...d,
      records: (d.records ?? []).map((r) => ({ ...r, work_hours: Number(r.work_hours) || 0, ot_hours: Number(r.ot_hours) || 0 })),
    })),

  // ---- Nghỉ phép (LeaveController, migration 005) ----
  /** { available, balance: { year, quota, used, pending, remaining }, requests } */
  myLeave: () => callApi("employee/leave"),
  createLeave: ({ type, personal_event, start_date, end_date, reason }) =>
    callApi("employee/leave", {
      method: "POST",
      data: { type, ...(personal_event ? { personal_event } : {}), start_date, end_date, reason },
    }),
  cancelLeave: (id) => callApi("employee/leave/cancel", { method: "POST", params: { id } }),
  leaveRequests: (status) => callApi("leave/requests", { params: status ? { status } : undefined }),
  /** decision: "APPROVED" | "REJECTED" (từ chối bắt buộc có ghi chú). */
  reviewLeave: (id, decision, note) => callApi("leave/review", { method: "POST", params: { id }, data: { decision, note } }),

  // ---- Hồ sơ của chính mình ----
  /** `avatar` là data URL (đã thu nhỏ) hoặc null để xoá. */
  updateAvatar: (avatar) => callApi("profile/avatar", { method: "POST", data: { avatar } }),

  // ---- Quản lý nhân viên (HR) ----
  employees: () => callApi("employees").then(toNumberList),
  updateEmployee: (id, e) =>
    callApi("employees/update", { method: "PUT", params: { id }, data: { ...employeePayload(e, false), reason: String(e.reason ?? "").trim() } }),
  deleteEmployee: (id) => callApi("employees/delete", { method: "DELETE", params: { id } }),
  /** Nhật ký chỉnh sửa hồ sơ: [{ id, field, old_value, new_value, changed_at, changed_by_name, changed_by_code }] */
  employeeHistory: (id) => callApi("employees/history", { params: { id } }),

  // ---- Hợp đồng (ContractController) ----
  contracts: () => callApi("contracts").then(toNumberList),
  /** Hợp đồng xác định thời hạn đã/sắp hết hạn (migration 019). */
  contractsExpiring: (days = 30) => callApi("contracts/expiring", { params: { days } }).then(toNumberList),
  /** Chấm dứt hợp đồng: ngày chấm dứt và lý do 10–500 ký tự. */
  terminateContract: (data) => callApi("contracts/terminate", { method: "POST", data }),
  /** Gia hạn hợp đồng xác định thời hạn; lần thứ ba trở đi thành không xác định thời hạn (Điều 20 BLLĐ 2019). */
  renewContract: (data) => callApi("contracts/renew", { method: "POST", data }),
  /** Phụ lục hợp đồng (thay đổi ngoài lương). */
  contractAddenda: (contractId) => callApi("contracts/addenda", { params: { contract_id: contractId } }).then(toNumberList),
  addContractAddendum: (data) => callApi("contracts/addenda", { method: "POST", data }),
  salaryAdjustments: (contractId) =>
    callApi("contracts/adjustments", { params: { contract_id: contractId } }).then(toNumberList),
  createSalaryAdjustment: (contractId, adjustment) =>
    callApi("contracts/adjustments", {
      method: "POST",
      params: { contract_id: contractId },
      data: {
        base_salary: Number(adjustment.base_salary),
        insurance_salary: Number(adjustment.insurance_salary),
        // Phụ cấp theo từng khoản; backend cộng thành tổng `allowance`.
        allowance_items: Object.fromEntries(
          Object.entries(adjustment.allowance_items ?? {}).map(([k, v]) => [k, Number(v) || 0]),
        ),
        dependents_count: Number(adjustment.dependents_count),
        reason: adjustment.reason,
      },
    }).then(toNumbers),

  // ---- Bảng lương (ACCOUNTANT) ----
  payrollPeriods: () => callApi("payroll/periods").then(toNumberList),
  payrollItems: (periodId) => callApi("payroll/items", { params: { period_id: periodId } }),
  payrollRoster: () => callApi("payroll/roster").then(toNumberList),

  // ---- Chấm công & OT ----
  /** Tạo kỳ lương mới (Tháng/Năm) — month_year dạng "YYYY-MM". */
  createPayrollPeriod: ({ month_year }) =>
    callApi("payroll/periods", {
      method: "POST",
      data: { month_year },
    }).then(toNumbers),
  /** Lưới chấm công của một kỳ: mọi nhân viên + ngày công / giờ OT đã nhập (nếu có). */
  payrollAttendance: (periodId) =>
    callApi("payroll/attendance", { params: { period_id: periodId } }).then((d) => ({
      period: toNumbers(d?.period),
      items: toNumberList(d?.items),
    })),
  /** Lưu giờ OT kèm lý do riêng từng nhân viên; ngày công lấy từ chấm công theo ngày. */
  saveAttendance: (periodId, entries) =>
    callApi("payroll/attendance", {
      method: "PUT",
      data: {
        period_id: periodId,
        entries: entries.map((e) => ({ user_id: e.user_id, ot_hours: Number(e.ot_hours), reason: e.reason })),
      },
    }),
  payrollChanges: (periodId, userId) =>
    callApi("payroll/changes", { params: { period_id: periodId, user_id: userId } }).then(toNumberList),
  /** Import file Excel OT (.xlsx): cột Mã NV · Giờ OT · Lý do. */
  importAttendance: (periodId, file) => {
    const form = new FormData();
    form.append("period_id", String(periodId));
    form.append("file", file);
    return callApi("payroll/import", { method: "POST", data: form, timeout: 60000 });
  },
  calculatePayroll: ({ user_id, period_id, ot_hours, reason }) =>
    callApi("payroll/calculate", {
      method: "POST",
      data: { user_id, period_id, ot_hours: Number(ot_hours), reason },
    }),
  runPayroll: (periodId, reasons) =>
    callApi("payroll/run", { method: "POST", data: { period_id: periodId, reasons } }),
  /** Khoá sổ kỳ lương (DRAFT → LOCKED): phát hành phiếu lương cho nhân viên. */
  lockPayroll: (periodId) => callApi("payroll/lock", { method: "POST", data: { period_id: periodId } }),
  /** Kế toán xác nhận đã chuyển khoản xong (LOCKED → PAID). */
  markPayrollPaid: (periodId) => callApi("payroll/pay", { method: "POST", data: { period_id: periodId } }),
  /** Thưởng/tạm ứng/khấu trừ của kỳ (migration 018). */
  payrollExtras: (periodId) => callApi("payroll/extras", { params: { period_id: periodId } }).then(toNumberList),
  addPayrollExtra: (data) => callApi("payroll/extras", { method: "POST", data }),
  deletePayrollExtra: (id) => callApi("payroll/extras/delete", { method: "POST", data: { id } }),
  /** Sửa sai kỳ đã khóa/chi trả bằng khoản điều chỉnh cộng vào kỳ đích (migration 016). */
  addPriorAdjustment: (data) => callApi("payroll/prior-adjustments", { method: "POST", data }),
  /** Đối chiếu giờ OT đã lưu với giờ ra thực tế (chỉ đọc). */
  overtimeCheck: (periodId) => callApi("payroll/overtime-check", { params: { period_id: periodId } }),
  /** Phiếu làm thêm của chính nhân viên (migration 021). */
  myOvertimeRequests: () => callApi("employee/overtime-requests"),
  createOvertimeRequest: (data) => callApi("employee/overtime-requests", { method: "POST", data }),
  cancelOvertimeRequest: (id) => callApi("employee/overtime-requests/cancel", { method: "POST", data: { id } }),
  /** HR: danh sách phiếu, lọc theo trạng thái và tháng. */
  overtimeRequests: ({ status, month } = {}) =>
    callApi("overtime/requests", { params: { ...(status ? { status } : {}), ...(month ? { month } : {}) } }),
  reviewOvertimeRequest: ({ id, decision, note }) =>
    callApi("overtime/review", { method: "POST", data: { id, decision, note } }),
  /** Tổng giờ OT đã duyệt của từng nhân viên trong tháng. */
  overtimeTotals: (month) => callApi("overtime/totals", { params: { month } }),
  /** Làm việc từ xa / công tác (migration 024). */
  myWorkLocationRequests: () => callApi("employee/work-location"),
  createWorkLocationRequest: (data) => callApi("employee/work-location", { method: "POST", data }),
  cancelWorkLocationRequest: (id) => callApi("employee/work-location/cancel", { method: "POST", data: { id } }),
  workLocationRequests: ({ status, month } = {}) =>
    callApi("work-location/requests", { params: { ...(status ? { status } : {}), ...(month ? { month } : {}) } }),
  reviewWorkLocationRequest: ({ id, decision, note }) =>
    callApi("work-location/review", { method: "POST", data: { id, decision, note } }),
  /** Báo cáo công việc hằng tuần (migration 025). */
  myWeeklyReports: () => callApi("employee/work-reports"),
  submitWeeklyReport: ({ week_start, content }) => callApi("employee/work-reports", { method: "POST", data: { week_start, content } }),
  missingWeeklyReports: (weekStart) => callApi("work-reports/missing", { params: { week_start: weekStart } }),
  /** Chấm công khuôn mặt tại văn phòng (migration 026). */
  faceStatus: () => callApi("attendance/face/status"),
  /** Đăng ký khuôn mặt. Đăng ký lại cần currentPassword (backend kiểm tra). */
  enrollFace: ({ descriptor, consent, currentPassword }) =>
    callApi("attendance/face/enroll", {
      method: "POST",
      data: { descriptor, consent, ...(currentPassword ? { current_password: currentPassword } : {}) },
    }),
  punchFace: ({ type, descriptor }) => callApi("attendance/punch", { method: "POST", data: { type, descriptor } }),
  /** OTP chấm công từ xa/công tác (migration 027). */
  /** Gửi mã chấm vào cho một ngày làm từ xa/công tác (có thể gửi trước vài ngày). */
  otpRequest: (workDate) => callApi("attendance/otp/request", { method: "POST", data: { work_date: workDate } }),
  /** Nhập mã để chấm vào hôm nay. */
  otpVerify: ({ code }) => callApi("attendance/otp/verify", { method: "POST", data: { code } }),
  /** Trợ lý hỏi đáp chính sách (Gemini, chỉ dùng tài liệu SRS/README). */
  askPolicy: ({ conversationId, question }) =>
    callApi("chat/ask", { method: "POST", data: { question, ...(conversationId ? { conversation_id: conversationId } : {}) } }),
  /** Poly AI: đoạn chat mới (có câu chào), lịch sử, và tin nhắn của một đoạn chat. */
  chatNew: () => callApi("chat/new", { method: "POST" }),
  chatConversations: () => callApi("chat/conversations"),
  chatMessages: (conversationId) => callApi("chat/messages", { params: { conversation_id: conversationId } }),
  /** Xoá một đoạn chat của chính người dùng. */
  chatDelete: (conversationId) => callApi("chat/delete", { method: "POST", data: { conversation_id: conversationId } }),
  /** Phản hồi 👍 (up) / 👎 (down) cho một câu trả lời; null để bỏ phản hồi. */
  chatFeedback: (messageId, rating) => callApi("chat/feedback", { method: "POST", data: { message_id: messageId, rating } }),
  /** Số liệu phản hồi cho HR (không có tên người hỏi). */
  chatFeedbackReport: () => callApi("chat/feedback-report"),
  /** Tạo đơn nghỉ từ thẻ nháp của Poly AI: dùng đúng API đơn nghỉ hiện có, người dùng đã xác nhận. */
  /** Chấm ra làm từ xa/công tác, không cần OTP. */
  remoteCheckout: () => callApi("attendance/remote/checkout", { method: "POST" }),
  /** HR đặt lại hồ sơ khuôn mặt của một nhân viên. */
  resetFace: (userId) => callApi("attendance/face/reset", { method: "POST", data: { user_id: userId } }),
  officeNetworks: () => callApi("office/networks"),
  addOfficeNetwork: (data) => callApi("office/networks", { method: "POST", data }),
  /** HR: phiếu ngoại lệ cho phiếu đã quá hạn; người khác với người tạo phải duyệt. */
  createLateOvertimeRequest: (data) => callApi("overtime/late", { method: "POST", data }),
  /** Áp dụng giờ OT theo giờ ra cho kỳ đang nháp; lý do 10–500 ký tự. */
  applyOvertimeCorrection: ({ period_id, reason }) => callApi("payroll/overtime-check", { method: "POST", data: { period_id, reason } }),

  // ---- Danh mục dùng chung từ CSDL (MetaController) ----
  /** Chi nhánh, phòng ban, ENUM trạng thái, ngày lễ, tham số luật tính lương, cấu trúc hợp đồng… */
  meta: () => callApi("meta"),

  // ---- Lương tạm tính theo tiến trình chấm công ----
  payrollEstimate: (month) => callApi("employee/payroll-estimate", { params: month ? { month } : undefined }),
  notifications: (unreadOnly = false) =>
    callApi("employee/notifications", { params: unreadOnly ? { unread: 1 } : undefined }).then((d) => ({
      notifications: toNumberList(d?.notifications),
      unread_count: Number(d?.unread_count ?? 0),
    })),
  markNotificationRead: (id = null) =>
    callApi("employee/notifications", {
      method: "POST",
      data: id === null ? {} : { id },
    }),

  // ---- Hướng dẫn lần đầu đăng nhập ----
  completeTutorial: () => callApi("tutorial/complete", { method: "POST" }),
  resetTutorial: () => callApi("tutorial/reset", { method: "POST" }),

  // ---- Hồ sơ hợp đồng: tải lên → đọc → kiểm tra pháp lý → duyệt tạo tài khoản ----
  downloadContractTemplate: () => downloadFile("contracts/template", {}, "Mau-hop-dong-lao-dong-PeopleOS.docx"),
  contractDocuments: (status) => callApi("contracts/documents", { params: status ? { status } : undefined }),
  contractDocument: (id) => callApi("contracts/documents/show", { params: { id } }),
  uploadContractDocument: ({ contract, scan }) =>
    callApi("contracts/documents/upload", { method: "POST", data: multipart({ contract, scan }), timeout: 60000 }),
  attachContractScan: (id, scan) =>
    callApi("contracts/documents/scan", { method: "POST", data: multipart({ id, scan }), timeout: 60000 }),
  /** Đọc ảnh CCCD mặt trước và/hoặc mặt sau (OCR cục bộ), đối chiếu với hồ sơ id nếu có. Không lưu ảnh. */
  checkContractCccd: ({ cccd, cccdBack, id }) =>
    callApi("contracts/documents/cccd-check", {
      method: "POST",
      data: multipart({ cccd, cccd_back: cccdBack, id }),
      // Mỗi mặt thử 3 hướng xoay nên có thể mất 10–20 giây.
      timeout: 90000,
    }),
  downloadContractFile: (id, kind) => downloadFile("contracts/documents/file", { id, kind }, kind === "scan" ? "scan" : "hop-dong.docx"),
  contractFileUrl: (id, kind) => apiFileUrl("contracts/documents/file", { id, kind }),
  createContractDraft: (raw, candidateId, userId) =>
    callApi("contracts/documents/draft", { method: "POST", data: { raw, candidate_id: candidateId ?? null, user_id: userId ?? null }, timeout: 60000 }),
  probationEmployees: () => callApi("employees/probation"),
  reviewProbation: (userId, decision, note) => callApi("employees/probation/review", { method: "POST", data: { user_id: userId, decision, note } }),
  candidates: () => callApi("candidates"),
  createCandidate: (data) => callApi("candidates/create", { method: "POST", data }),
  jobPostings: () => callApi("job-postings"),
  inboundEmails: () => callApi("inbound-emails"),
  assignInboundEmail: (id, jobPostingId) => callApi("inbound-emails/assign", { method: "POST", data: { id, job_posting_id: jobPostingId } }),
  submitCandidateCv: (data) => callApi("candidates/cv", { method: "POST", data: multipart(data), timeout: 120000 }),
  updateCandidate: (data) => callApi("candidates/update", { method: "POST", data }),
  setCandidateStatus: (id, status, note, extra = {}) => callApi("candidates/status", { method: "POST", data: { id, status, note, ...extra } }),
  inviteCandidate: (id, interview_time, location) => callApi("candidates/invite", { method: "POST", data: { id, interview_time, location } }),
  updateContractDraft: (id, raw) => callApi("contracts/documents/draft-update", { method: "POST", data: { id, raw }, timeout: 60000 }),
  approveContractDocument: (id, note) => callApi("contracts/documents/approve", { method: "POST", data: { id, note } }),
  rejectContractDocument: (id, note) => callApi("contracts/documents/reject", { method: "POST", data: { id, note } }),
};
