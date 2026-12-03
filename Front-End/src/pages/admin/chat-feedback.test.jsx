import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import ChatFeedbackPage, { downRate } from "@/pages/admin/chat-feedback";
import { api as apiMock } from "@/lib/api";

vi.mock("@/lib/api", () => ({
  api: { chatFeedbackReport: vi.fn() },
}));

function renderPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <ChatFeedbackPage />
    </QueryClientProvider>
  );
}

describe("downRate", () => {
  it("tính tỉ lệ 👎 theo phần trăm, làm tròn", () => {
    expect(downRate(3, 1)).toBe(25);
    expect(downRate(0, 2)).toBe(100);
    expect(downRate(2, 1)).toBe(33);
  });

  it("chưa có phản hồi thì tỉ lệ là 0", () => {
    expect(downRate(0, 0)).toBe(0);
  });
});

describe("Phản hồi Poly AI (HR)", () => {
  it("hiện tổng 👍 👎, bảng theo đường xử lý, và câu hỏi bị 👎", async () => {
    apiMock.chatFeedbackReport.mockResolvedValue({
      by_route: [
        { route: "policy", up: 3, down: 1 },
        { route: "template", up: 5, down: 0 },
      ],
      recent_down_policy: [{ intent: "policy", question: "Thử việc tối đa bao nhiêu ngày?" }],
      policy_index: { has_cache: true, fresh: false },
    });
    renderPage();
    expect(await screen.findByText("Tài liệu chính sách")).toBeInTheDocument();
    expect(screen.getByText("Mẫu nội bộ (dữ liệu cá nhân)")).toBeInTheDocument();
    expect(screen.getByText("Thử việc tối đa bao nhiêu ngày?")).toBeInTheDocument();
    expect(screen.getByText("Chỉ mục tài liệu đã cũ")).toBeInTheDocument();
  });

  it("chưa có phản hồi thì hiện thông báo trống", async () => {
    apiMock.chatFeedbackReport.mockResolvedValue({ by_route: [], recent_down_policy: [], policy_index: { has_cache: true, fresh: true } });
    renderPage();
    expect(await screen.findByText("Chưa có phản hồi nào")).toBeInTheDocument();
    expect(screen.getByText("Chỉ mục tài liệu khớp với SRS và README")).toBeInTheDocument();
  });
});
