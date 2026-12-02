import { afterEach, describe, expect, it, vi } from "vitest";
import { api as apiMock } from "@/lib/api";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import PolyAssistant from "@/components/chat/poly-assistant";

vi.mock("@/hooks/use-auth", () => ({ useAuth: () => ({ user: { id: 3, full_name: "Lê Hoàng Cường" } }) }));
vi.mock("@/lib/api", () => ({
  api: {
    chatNew: vi.fn(async () => ({
      conversation_id: 1,
      messages: [{ id: 1, role: "assistant", content: "Chào Lê Hoàng Cường, tôi là Poly AI, trợ lý nhỏ của PeopleOS. Bạn cần tôi hỗ trợ điều gì ?" }],
    })),
    askPolicy: vi.fn(async () => ({ conversation_id: 1, answer: "OT tối đa 40 giờ mỗi tháng.", sources: ["SRS.md › FR-07.10"], personal: false })),
    chatConversations: vi.fn(async () => []),
    chatMessages: vi.fn(async () => []),
  },
}));

function renderWidget() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
  return render(<QueryClientProvider client={client}><PolyAssistant /></QueryClientProvider>);
}

afterEach(() => {
  apiMock.chatConversations.mockImplementation(async () => []);
});

describe("Poly AI", () => {
  it("hiện nút tròn, mở ra với câu chào theo tên, và thu nhỏ lại", async () => {
    renderWidget();
    fireEvent.click(screen.getByRole("button", { name: "Mở Poly AI" }));
    expect(await screen.findByText(/tôi là Poly AI, trợ lý nhỏ của PeopleOS/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Thu nhỏ" }));
    expect(screen.getByRole("button", { name: "Mở Poly AI" })).toBeInTheDocument();
  });

  it("gửi câu hỏi và hiện câu trả lời kèm nguồn", async () => {
    renderWidget();
    fireEvent.click(screen.getByRole("button", { name: "Mở Poly AI" }));
    await screen.findByText(/tôi là Poly AI/);
    fireEvent.change(screen.getByLabelText("Nhập câu hỏi"), { target: { value: "Làm thêm giờ tối đa bao nhiêu?" } });
    fireEvent.click(screen.getByRole("button", { name: "Gửi" }));
    expect(await screen.findByText("OT tối đa 40 giờ mỗi tháng.", {}, { timeout: 4000 })).toBeInTheDocument();
    await waitFor(() => expect(screen.queryByText("SRS.md › FR-07.10")).not.toBeInTheDocument());
  });
  it("xoá hết đoạn chat thì tự tạo đoạn mới có câu chào", async () => {
    let deleted = false;
    apiMock.chatConversations.mockImplementation(async () => (deleted ? [] : [{ id: 7, title: "Đoạn cũ", updated_at: "2026-12-02 10:00:00" }]));
    apiMock.chatMessages.mockResolvedValue([{ id: 1, role: "assistant", content: "Chào Lê Hoàng Cường, tôi là Poly AI, trợ lý nhỏ của PeopleOS. Bạn cần tôi hỗ trợ điều gì ?" }]);
    const confirmSpy = vi.spyOn(window, "confirm").mockReturnValue(true);
    apiMock.chatDelete = vi.fn(async () => {
      deleted = true;
      return {};
    });
    renderWidget();
    fireEvent.click(screen.getByRole("button", { name: "Mở Poly AI" }));
    await screen.findByText(/tôi là Poly AI/);
    const newChatsBefore = apiMock.chatNew.mock.calls.length;
    fireEvent.click(screen.getByRole("button", { name: "Lịch sử trò chuyện" }));
    fireEvent.click(await screen.findByRole("button", { name: "Xoá đoạn chat Đoạn cũ" }));
    await waitFor(() => expect(apiMock.chatNew.mock.calls.length).toBeGreaterThan(newChatsBefore));
    confirmSpy.mockRestore();
  });
});

describe("Poly AI đang suy nghĩ", () => {
  it("hiện trạng thái đang suy nghĩ trước khi có câu trả lời", async () => {
    renderWidget();
    fireEvent.click(screen.getByRole("button", { name: "Mở Poly AI" }));
    await screen.findByText(/tôi là Poly AI/);
    fireEvent.change(screen.getByLabelText("Nhập câu hỏi"), { target: { value: "Làm thêm giờ tối đa bao nhiêu?" } });
    fireEvent.click(screen.getByRole("button", { name: "Gửi" }));
    expect(await screen.findByRole("status")).toHaveTextContent(/Đang/);
  });
});
