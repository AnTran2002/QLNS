import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { beforeEach, describe, expect, it, vi } from "vitest";
import EmployeeOvertimePage, { validateOvertimeForm } from "@/pages/employee/overtime";
import OvertimeReviewPage, { rejectNoteError } from "@/pages/admin/overtime-review";

vi.mock("@/lib/api", () => ({
  api: {
    myOvertimeRequests: vi.fn(),
    createOvertimeRequest: vi.fn(),
    cancelOvertimeRequest: vi.fn(),
    overtimeRequests: vi.fn(),
    reviewOvertimeRequest: vi.fn(),
    overtimeTotals: vi.fn(),
  },
}));

import { api } from "@/lib/api";

function renderWithClient(ui) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(<QueryClientProvider client={client}>{ui}</QueryClientProvider>);
}

beforeEach(() => vi.clearAllMocks());

describe("Kiểm tra phiếu làm thêm phía client (khớp backend)", () => {
  const base = { date: "2026-11-28", start: "17:30", end: "19:00", reason: "Hoàn thiện báo cáo gửi khách hàng", today: "2026-12-02" };

  it("phiếu hợp lệ không có lỗi", () => {
    expect(validateOvertimeForm(base)).toBe("");
  });

  it("từ chối ngày trong tương lai, giờ đảo ngược, quá 4 giờ, lý do ngắn", () => {
    expect(validateOvertimeForm({ ...base, date: "2026-12-10" })).toMatch(/tương lai/);
    expect(validateOvertimeForm({ ...base, start: "19:00", end: "17:30" })).toMatch(/sau giờ bắt đầu/);
    expect(validateOvertimeForm({ ...base, start: "17:30", end: "22:00" })).toMatch(/tối đa 4 giờ/);
    expect(validateOvertimeForm({ ...base, reason: "ngắn" })).toMatch(/10 đến 500/);
  });

  it("quá hạn 7 ngày thì không tạo phiếu thường", () => {
    expect(validateOvertimeForm({ ...base, date: "2026-11-20" })).toMatch(/Đã quá hạn 7 ngày/);
    expect(validateOvertimeForm({ ...base, date: "2026-11-25" })).toBe("");
  });

  it("lý do từ chối cần tối thiểu 3 ký tự", () => {
    expect(rejectNoteError("  ab ")).not.toBe("");
    expect(rejectNoteError("Chưa có yêu cầu")).toBe("");
  });
});

describe("Trang làm thêm của nhân viên", () => {
  it("hiển thị phiếu và trạng thái, cho huỷ phiếu đang chờ", async () => {
    api.myOvertimeRequests.mockResolvedValue([
      { id: 1, work_date: "2026-11-05", start_time: "17:30:00", end_time: "19:00:00", status: "PENDING", review_note: null },
      { id: 2, work_date: "2026-11-03", start_time: "17:30:00", end_time: "18:00:00", status: "APPROVED", review_note: null },
    ]);
    renderWithClient(<EmployeeOvertimePage />);
    expect(await screen.findByText("Chờ duyệt")).toBeInTheDocument();
    expect(screen.getByText("Đã duyệt")).toBeInTheDocument();
    expect(screen.getAllByRole("button", { name: /Huỷ/ })).toHaveLength(1);
  });

  it("không gửi phiếu khi lý do quá ngắn", async () => {
    const user = userEvent.setup();
    api.myOvertimeRequests.mockResolvedValue([]);
    renderWithClient(<EmployeeOvertimePage />);
    await user.type(await screen.findByLabelText("Công việc làm thêm"), "ngắn");
    await user.click(screen.getByRole("button", { name: /Gửi phiếu/ }));
    expect(await screen.findByText(/Chọn ngày làm thêm|10 đến 500/)).toBeInTheDocument();
    expect(api.createOvertimeRequest).not.toHaveBeenCalled();
  });
});

describe("Trang duyệt làm thêm của HR", () => {
  const pending = {
    id: 7, user_id: 2, employee_code: "NV002", full_name: "Trần Thị Bình", work_date: "2026-11-05",
    start_time: "17:30:00", end_time: "19:00:00", reason: "Hoàn thiện báo cáo gửi khách hàng", status: "PENDING",
  };

  it("hiển thị tổng OT đã duyệt của từng nhân viên và cảnh báo vượt 40 giờ", async () => {
    api.overtimeRequests.mockResolvedValue([]);
    api.overtimeTotals.mockResolvedValue([
      { user_id: 2, employee_code: "NV002", full_name: "Trần Thị Bình", approved_ot_hours: 1.5, monthly_limit: 40, over_limit: false },
      { user_id: 3, employee_code: "NV003", full_name: "Lê Hoàng Cường", approved_ot_hours: 41.25, monthly_limit: 40, over_limit: true },
    ]);
    renderWithClient(<OvertimeReviewPage />);
    expect(await screen.findByText("1.50 giờ")).toBeInTheDocument();
    expect(screen.getByText("41.25 giờ")).toBeInTheDocument();
    expect(screen.getByText("Vượt 40 giờ")).toBeInTheDocument();
  });

  it("duyệt phiếu gọi đúng API với quyết định APPROVED", async () => {
    const user = userEvent.setup();
    api.overtimeRequests.mockResolvedValue([pending]);
    api.overtimeTotals.mockResolvedValue([]);
    api.reviewOvertimeRequest.mockResolvedValue({ id: 7, status: "APPROVED" });
    renderWithClient(<OvertimeReviewPage />);
    await user.click(await screen.findByRole("button", { name: /Duyệt/ }));
    await waitFor(() => expect(api.reviewOvertimeRequest).toHaveBeenCalledWith({ id: 7, decision: "APPROVED" }));
  });

  it("từ chối không có lý do bị chặn ở client", async () => {
    const user = userEvent.setup();
    api.overtimeRequests.mockResolvedValue([pending]);
    api.overtimeTotals.mockResolvedValue([]);
    renderWithClient(<OvertimeReviewPage />);
    await user.click(await screen.findByRole("button", { name: /Từ chối/ }));
    await user.click(screen.getByRole("button", { name: /Xác nhận từ chối/ }));
    expect(await screen.findByText(/tối thiểu 3 ký tự/)).toBeInTheDocument();
    expect(api.reviewOvertimeRequest).not.toHaveBeenCalled();
  });
});
