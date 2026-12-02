import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import RemoteReviewPage from "@/pages/admin/remote-review";

vi.mock("@/hooks/use-auth", () => ({ useAuth: () => ({ user: { id: 1 } }) }));
vi.mock("@/lib/api", () => ({
  api: {
    workLocationRequests: vi.fn(async () => [
      { id: 10, user_id: 1, employee_code: "NV001", full_name: "HR A", type: "REMOTE", start_date: "2026-12-07", end_date: "2026-12-07", days: 1, purpose: "Phiếu của chính HR A", status: "PENDING", created_by: 1 },
      { id: 11, user_id: 8, employee_code: "NV008", full_name: "HR B", type: "REMOTE", start_date: "2026-12-08", end_date: "2026-12-08", days: 1, purpose: "Phiếu của HR B", status: "PENDING", created_by: 8 },
    ]),
    reviewWorkLocationRequest: vi.fn(),
    missingWeeklyReports: vi.fn(async () => []),
  },
}));

function renderPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(<QueryClientProvider client={client}><RemoteReviewPage /></QueryClientProvider>);
}

describe("Duyệt phiếu từ xa: HR không tự duyệt phiếu của mình", () => {
  it("phiếu của chính HR chỉ hiện ghi chú, không có nút duyệt", async () => {
    renderPage();
    expect(await screen.findByText("Phiếu của bạn, cần HR khác duyệt")).toBeInTheDocument();
  });

  it("phiếu của HR khác vẫn có nút Duyệt", async () => {
    renderPage();
    await screen.findByText("Phiếu của bạn, cần HR khác duyệt");
    expect(screen.getAllByRole("button", { name: /Duyệt/ })).toHaveLength(1);
  });
});
