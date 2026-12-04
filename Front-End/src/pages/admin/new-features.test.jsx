import { render, screen, waitFor, fireEvent } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { PayrollExtrasSection, validateReason } from "@/pages/admin/payroll-extras";
import { ExpiringContractsPanel, TerminateDialog } from "@/pages/admin/contract-lifecycle";
import { OvertimeCheckSection } from "@/pages/admin/overtime-check";

vi.mock("@/lib/api", () => ({
  api: {
    payrollExtras: vi.fn(),
    addPayrollExtra: vi.fn(),
    deletePayrollExtra: vi.fn(),
    addPriorAdjustment: vi.fn(),
    contractsExpiring: vi.fn(),
    terminateContract: vi.fn(),
    contractAddenda: vi.fn(),
    addContractAddendum: vi.fn(),
    overtimeCheck: vi.fn(),
    applyOvertimeCorrection: vi.fn(),
  },
}));

import { api } from "@/lib/api";

function renderWithClient(ui) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(<QueryClientProvider client={client}>{ui}</QueryClientProvider>);
}

const period = { id: 2, month_year: "2026-11", status: "DRAFT" };
const periods = [
  { id: 1, month_year: "2026-10", status: "PAID" },
  period,
];
const employees = [{ id: 2, full_name: "Trần Thị Bình", employee_code: "NV002" }];

beforeEach(() => {
  vi.clearAllMocks();
});

describe("Hàm kiểm tra lý do (giống backend 10–500 ký tự)", () => {
  it("từ chối lý do quá ngắn và quá dài, chấp nhận lý do hợp lệ", () => {
    expect(validateReason("ngắn")).not.toBe("");
    expect(validateReason("x".repeat(501))).not.toBe("");
    expect(validateReason("Thưởng dự án Q4")).toBe("");
  });

  it("cắt khoảng trắng đầu cuối trước khi đếm", () => {
    expect(validateReason("     ngắn     ")).not.toBe("");
  });
});

describe("Thưởng, tạm ứng, khấu trừ của kỳ", () => {
  it("hiển thị các khoản đã ghi của kỳ", async () => {
    api.payrollExtras.mockResolvedValue([
      { id: 1, full_name: "Trần Thị Bình", employee_code: "NV002", kind: "BONUS", amount: 2000000, reason: "Thưởng hoàn thành dự án" },
    ]);
    renderWithClient(<PayrollExtrasSection period={period} editable periods={periods} employees={employees} />);
    expect(await screen.findByText("Trần Thị Bình")).toBeInTheDocument();
    expect(screen.getByText("Thưởng")).toBeInTheDocument();
  });

  it("kỳ đã khóa: không cho thêm hoặc xoá khoản", async () => {
    api.payrollExtras.mockResolvedValue([
      { id: 1, full_name: "Trần Thị Bình", employee_code: "NV002", kind: "ADVANCE", amount: 1000000, reason: "Tạm ứng theo đề nghị" },
    ]);
    renderWithClient(<PayrollExtrasSection period={{ id: 1, month_year: "2026-10", status: "PAID" }} editable={false} periods={periods} employees={employees} />);
    await screen.findByText("Trần Thị Bình");
    expect(screen.getByRole("button", { name: /Thêm khoản/ })).toBeDisabled();
    expect(screen.queryByRole("button", { name: /Xoá khoản/ })).not.toBeInTheDocument();
  });

  it("chặn gửi form khi chưa chọn nhân viên, không gọi API", async () => {
    const user = userEvent.setup();
    api.payrollExtras.mockResolvedValue([]);
    renderWithClient(<PayrollExtrasSection period={period} editable periods={periods} employees={employees} />);
    await user.click(await screen.findByRole("button", { name: /Thêm khoản/ }));
    await user.type(screen.getByLabelText("Số tiền (đ)"), "500000");
    await user.type(screen.getByLabelText("Lý do"), "Lý do đủ dài để qua kiểm tra");
    await user.click(screen.getByRole("button", { name: "Ghi nhận" }));
    expect(await screen.findByText("Chọn nhân viên nhận khoản này")).toBeInTheDocument();
    expect(api.addPayrollExtra).not.toHaveBeenCalled();
  });
});

describe("Đối chiếu giờ OT với giờ ra", () => {
  const mismatch = {
    id: 7, employee_code: "NV002", full_name: "Trần Thị Bình", work_date: "2026-11-03",
    check_out: "17:46:00", shift_end: "17:30:00", ot_hours: "0.50", expected_ot_hours: 0.27,
  };

  it("hiển thị dòng lệch với giá trị đang lưu và giá trị theo giờ ra", async () => {
    api.overtimeCheck.mockResolvedValue({ mismatches: [mismatch], skipped_count: 4, over_monthly_limit: [], monthly_limit: 40 });
    renderWithClient(<OvertimeCheckSection period={{ id: 2, month_year: "2026-11", status: "DRAFT" }} />);
    expect(await screen.findByText("Trần Thị Bình")).toBeInTheDocument();
    expect(screen.getByText("0.27 giờ")).toBeInTheDocument();
    expect(screen.getByText("0.50 giờ")).toBeInTheDocument();
  });

  it("kỳ đã chi trả: chỉ xem, không có nút áp dụng", async () => {
    api.overtimeCheck.mockResolvedValue({ mismatches: [mismatch], skipped_count: 0, over_monthly_limit: [], monthly_limit: 40 });
    renderWithClient(<OvertimeCheckSection period={{ id: 1, month_year: "2026-10", status: "PAID" }} />);
    await screen.findByText("Trần Thị Bình");
    expect(screen.queryByRole("button", { name: /Áp dụng/ })).not.toBeInTheDocument();
    expect(screen.getByText(/đã chi trả nên không sửa dữ liệu công\/OT/)).toBeInTheDocument();
  });

  it("chặn áp dụng khi lý do quá ngắn, không gọi API", async () => {
    const user = userEvent.setup();
    api.overtimeCheck.mockResolvedValue({ mismatches: [mismatch], skipped_count: 0, over_monthly_limit: [], monthly_limit: 40 });
    renderWithClient(<OvertimeCheckSection period={{ id: 2, month_year: "2026-11", status: "DRAFT" }} />);
    await user.type(await screen.findByLabelText("Lý do điều chỉnh"), "ngắn");
    await user.click(screen.getByRole("button", { name: /Áp dụng 1 điều chỉnh/ }));
    expect(await screen.findByText(/Lý do cần từ 10 đến 500 ký tự/)).toBeInTheDocument();
    expect(api.applyOvertimeCorrection).not.toHaveBeenCalled();
  });

  it("vượt 40 giờ OT: cảnh báo và khoá nút áp dụng", async () => {
    api.overtimeCheck.mockResolvedValue({
      mismatches: [mismatch], skipped_count: 0, monthly_limit: 40,
      over_monthly_limit: [{ user_id: 2, total: 41.5, limit: 40 }],
    });
    renderWithClient(<OvertimeCheckSection period={{ id: 2, month_year: "2026-11", status: "DRAFT" }} />);
    expect(await screen.findByText(/vượt 40 giờ OT/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: /Áp dụng 1 điều chỉnh/ })).toBeDisabled();
  });
});

describe("Hợp đồng: cảnh báo và chấm dứt", () => {
  it("ẩn hoàn toàn cảnh báo khi không có hợp đồng cần xử lý", async () => {
    api.contractsExpiring.mockResolvedValue([]);
    const { container } = renderWithClient(<ExpiringContractsPanel onTerminate={() => {}} />);
    await waitFor(() => expect(api.contractsExpiring).toHaveBeenCalled());
    expect(container.querySelector("section")).toBeNull();
  });

  it("hiển thị hợp đồng sắp hết hạn với trạng thái đúng", async () => {
    api.contractsExpiring.mockResolvedValue([
      { contract_id: 12, full_name: "Lê Thị Ứng Viên", employee_code: "NV011", end_date: "2027-11-30", days_left: 363, state: "EXPIRING" },
    ]);
    renderWithClient(<ExpiringContractsPanel onTerminate={() => {}} />);
    expect(await screen.findByText("Lê Thị Ứng Viên")).toBeInTheDocument();
    expect(screen.getByText(/Còn 363 ngày/)).toBeInTheDocument();
  });

  it("chấm dứt: lý do quá ngắn bị chặn tại client, không gọi API", async () => {
    const user = userEvent.setup();
    renderWithClient(<TerminateDialog contract={{ id: 13, full_name: "Phạm Minh Test", employee_code: "TEST01" }} onOpenChange={() => {}} />);
    await user.type(screen.getByLabelText("Lý do"), "ngắn");
    await user.click(screen.getByRole("button", { name: "Chấm dứt" }));
    expect(await screen.findByText(/Lý do cần từ 10 đến 500 ký tự/)).toBeInTheDocument();
    expect(api.terminateContract).not.toHaveBeenCalled();
  });

  it("chấm dứt hợp đồng hợp lệ gửi đúng dữ liệu tới API", async () => {
    const user = userEvent.setup();
    api.terminateContract.mockResolvedValue({ contract_id: 13 });
    renderWithClient(<TerminateDialog contract={{ id: 13, full_name: "Phạm Minh Test", employee_code: "TEST01" }} onOpenChange={() => {}} />);
    fireEvent.change(screen.getByLabelText("Ngày chấm dứt"), { target: { value: "2026-12-01" } });
    await user.type(screen.getByLabelText("Lý do"), "Kết thúc thử việc theo thoả thuận");
    const file = new File(["%PDF-1.4"], "bien-ban.pdf", { type: "application/pdf" });
    await user.upload(screen.getByLabelText(/Biên bản chấm dứt đã ký/), file);
    await user.click(screen.getByLabelText("Biên bản đã có chữ ký của công ty"));
    await user.click(screen.getByLabelText("Biên bản đã có chữ ký của người lao động"));
    await user.click(screen.getByRole("button", { name: "Chấm dứt" }));
    await waitFor(() => expect(api.terminateContract).toHaveBeenCalledTimes(1));
    const form = api.terminateContract.mock.calls[0][0];
    expect(form).toBeInstanceOf(FormData);
    expect(form.get("contract_id")).toBe("13");
    expect(form.get("termination_date")).toBe("2026-12-01");
    expect(form.get("signed_by_company")).toBe("1");
    expect(form.get("signed_by_employee")).toBe("1");
    expect(form.get("minutes")).toBeInstanceOf(File);
  });

  it("không gửi chấm dứt khi chưa có biên bản đã ký của cả hai bên", async () => {
    const user = userEvent.setup();
    api.terminateContract.mockClear();
    renderWithClient(<TerminateDialog contract={{ id: 13, full_name: "Phạm Minh Test", employee_code: "TEST01" }} onOpenChange={() => {}} />);
    fireEvent.change(screen.getByLabelText("Ngày chấm dứt"), { target: { value: "2026-12-01" } });
    await user.type(screen.getByLabelText("Lý do"), "Kết thúc thử việc theo thoả thuận");
    await user.click(screen.getByRole("button", { name: "Chấm dứt" }));
    expect(api.terminateContract).not.toHaveBeenCalled();
    expect(await screen.findByText("Cần tải lên biên bản chấm dứt hợp đồng đã ký")).toBeInTheDocument();
  });
});
