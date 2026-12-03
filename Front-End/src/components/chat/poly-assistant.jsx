import { memo, useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Bot, History, Minus, Send, SquarePen, ThumbsDown, ThumbsUp, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { Input } from "@/components/ui/input";
import { useAuth } from "@/hooks/use-auth";
import { api } from "@/lib/api";
import { formatDate } from "@/lib/format";

/**
 * Poly AI — trợ lý của PeopleOS. Nút tròn nổi ở góc dưới phải; bấm để mở, thu nhỏ về nút tròn khi xong.
 * Lịch sử đoạn chat được lưu trên máy chủ theo người dùng, xem lại trong mục lịch sử.
 */
/** Memo: đổi trang không làm khung chat render lại, nên không giật khi chuyển tab. */
const PolyAssistant = memo(function PolyAssistant() {
  const { user } = useAuth();
  if (!user) return null;
  // Đưa thẳng ra thân trang (portal) để không bị các lớp của trang đang chuyển đè lên.
  return createPortal(
    <>
      <style>{POLY_VIEW_TRANSITION_CSS}</style>
      <PolyPanel />
    </>,
    document.body,
  );
});

export default PolyAssistant;

/**
 * Chuyển trang dùng View Transitions: ảnh chụp trang nằm trên cùng, nên nút Poly AI
 * bị che tạm (lỗi chớp). Gắn tên riêng để nút/khung chat thành lớp riêng, vẽ trên ảnh trang.
 */
const POLY_VIEW_TRANSITION = { viewTransitionName: "poly-assistant" };
/** Đưa lớp của nút/khung chat lên trên ảnh chụp trang khi chuyển tab (không còn khối đen che nút). */
const POLY_VIEW_TRANSITION_CSS = "::view-transition-group(poly-assistant){z-index:9999}";

const THINKING_STEPS =["Đang đọc câu hỏi…", "Đang tìm trong dữ liệu…", "Đang soạn câu trả lời…"];

/** Bong bóng "đang suy nghĩ": ba chấm nhảy và các bước tiến trình chung (không hiện nội dung suy luận nội bộ). */
function ThinkingBubble() {
  const [step, setStep] = useState(0);
  useEffect(() => {
    const t = setInterval(() => setStep((s) => (s + 1) % THINKING_STEPS.length), 900);
    return () => clearInterval(t);
  }, []);
  return (
    <div role="status" className="flex max-w-[92%] items-center gap-3 text-sm text-muted-foreground">
      <span className="flex gap-1" aria-hidden="true">
        <span className="size-1.5 animate-bounce rounded-full bg-current" />
        <span className="size-1.5 animate-bounce rounded-full bg-current [animation-delay:150ms]" />
        <span className="size-1.5 animate-bounce rounded-full bg-current [animation-delay:300ms]" />
      </span>
      <span>{THINKING_STEPS[step]}</span>
    </div>
  );
}

/**
 * Thẻ nháp đơn nghỉ do Poly AI soạn. Đơn chỉ gửi khi người dùng nhập lý do và bấm gửi;
 * máy chủ kiểm tra lại và dùng đúng API đơn nghỉ hiện có.
 */
function LeaveDraftCard({ action }) {
  const queryClient = useQueryClient();
  const [reason, setReason] = useState("");
  const [sent, setSent] = useState(false);
  const submit = useMutation({
    mutationFn: () =>
      api.createLeave({ type: action.leave_type, start_date: action.start_date, end_date: action.end_date, reason: reason.trim() }),
    onSuccess: () => {
      setSent(true);
      toast.success("Đã gửi đơn nghỉ, chờ HR duyệt");
      queryClient.invalidateQueries({ queryKey: ["leave"] });
    },
    onError: (err) => toast.error(err.message),
  });
  const range =
    action.start_date === action.end_date
      ? formatDate(action.start_date)
      : `${formatDate(action.start_date)} đến ${formatDate(action.end_date)}`;
  return (
    <div className="mt-2 space-y-2 rounded-xl border bg-muted/40 p-3 text-sm">
      <div className="font-medium">Đơn {action.label}</div>
      <div className="text-muted-foreground">
        {range} · {action.days} ngày làm việc
        {action.remaining !== null && action.remaining !== undefined ? ` · còn ${action.remaining} ngày phép` : ""}
      </div>
      {sent ? (
        <p className="text-muted-foreground">Đơn đã được gửi.</p>
      ) : (
        <form
          className="flex gap-2"
          onSubmit={(e) => {
            e.preventDefault();
            if (reason.trim().length >= 3 && !submit.isPending) submit.mutate();
          }}
        >
          <Input value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Lý do nghỉ" aria-label="Lý do nghỉ" maxLength={500} />
          <Button type="submit" size="sm" disabled={reason.trim().length < 3 || submit.isPending}>
            Gửi đơn
          </Button>
        </form>
      )}
    </div>
  );
}

/** Nút 👍/👎 dưới câu trả lời. Bấm lại cùng nút để bỏ phản hồi. */
function FeedbackBar({ message, onRate }) {
  const current = message.sources?.feedback;
  return (
    <div className="mt-1 flex gap-1" aria-label="Đánh giá câu trả lời">
      <Button variant="ghost" size="sm" aria-label="Hữu ích" aria-pressed={current === "up"} onClick={() => onRate(message, "up")}>
        <ThumbsUp className={current === "up" ? "size-3.5 fill-current" : "size-3.5"} />
      </Button>
      <Button variant="ghost" size="sm" aria-label="Chưa hữu ích" aria-pressed={current === "down"} onClick={() => onRate(message, "down")}>
        <ThumbsDown className={current === "down" ? "size-3.5 fill-current" : "size-3.5"} />
      </Button>
    </div>
  );
}

/** Hiện câu trả lời dần từng đoạn, như đang gõ. Câu ngắn hiện gần như ngay. */
function TypedAnswer({ text }) {
  const [shown, setShown] = useState("");
  useEffect(() => {
    let i = 0;
    const chunk = Math.max(1, Math.ceil(text.length / 60));
    const t = setInterval(() => {
      i = Math.min(text.length, i + chunk);
      setShown(text.slice(0, i));
      if (i >= text.length) clearInterval(t);
    }, 12);
    return () => clearInterval(t);
  }, [text]);
  return <p className="whitespace-pre-line">{shown}</p>;
}

function PolyPanel() {
  const queryClient = useQueryClient();
  const scrollRef = useRef(null);
  const [open, setOpen] = useState(false);
  const [view, setView] = useState("chat");
  const [conversationId, setConversationId] = useState(null);
  const [messages, setMessages] = useState([]);
  const [input, setInput] = useState("");

  const historyQuery = useQuery({
    queryKey: ["chat", "conversations"],
    queryFn: api.chatConversations,
    enabled: open && view === "history",
  });

  const newMutation = useMutation({
    mutationFn: api.chatNew,
    onSuccess: (data) => {
      setConversationId(data.conversation_id);
      setMessages(data.messages);
      setView("chat");
      queryClient.invalidateQueries({ queryKey: ["chat", "conversations"] });
    },
    onError: (err) => toast.error(err.message),
  });

  const askMutation = useMutation({
    mutationFn: (question) => api.askPolicy({ conversationId, question }),
    onSuccess: (data) => {
      setConversationId(data.conversation_id);
      setMessages((list) => [
        ...list,
        { id: data.message_id, role: "assistant", content: data.answer, sources: data.action ? { action: data.action } : null, animate: true },
      ]);
      queryClient.invalidateQueries({ queryKey: ["chat", "conversations"] });
    },
    onError: (err) => toast.error(err.message),
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => api.chatDelete(id),
    onSuccess: async (_data, id) => {
      toast.success("Đã xoá đoạn chat");
      const remaining = await queryClient.fetchQuery({ queryKey: ["chat", "conversations"], queryFn: api.chatConversations });
      if (remaining.length === 0) {
        // Xoá hết thì tự tạo đoạn chat mới có câu chào.
        setConversationId(null);
        setMessages([]);
        newMutation.mutate();
      } else if (id === conversationId) {
        // Xoá đoạn đang mở thì mở đoạn gần nhất còn lại.
        await openConversation(remaining[0].id);
      }
      queryClient.invalidateQueries({ queryKey: ["chat", "conversations"] });
    },
    onError: (err) => toast.error(err.message),
  });

  /** Ghi 👍/👎; bấm lại cùng nút thì bỏ phản hồi. Cập nhật ngay trên màn hình, rồi gửi lên máy chủ. */
  function rate(message, rating) {
    const next = message.sources?.feedback === rating ? null : rating;
    setMessages((list) =>
      list.map((m) => {
        if (m.id !== message.id) return m;
        const sources = { ...(m.sources ?? {}) };
        if (next) sources.feedback = next;
        else delete sources.feedback;
        return { ...m, sources };
      })
    );
    api.chatFeedback(message.id, next).catch((err) => toast.error(err.message));
  }

  function confirmDelete(id) {
    if (window.confirm("Xoá đoạn chat này? Không thể khôi phục.")) {
      deleteMutation.mutate(id);
    }
  }

  const openConversation = async (id) => {
    try {
      const rows = await api.chatMessages(id);
      setConversationId(id);
      setMessages(rows);
      setView("chat");
    } catch (err) {
      toast.error(err.message);
    }
  };

  /**
   * Bật lên: mở đoạn chat gần nhất trong lịch sử. Chỉ tạo đoạn chat mới (có câu chào)
   * khi lịch sử chưa có đoạn nào. Nếu đang có đoạn mở sẵn thì giữ nguyên.
   */
  async function startOpen() {
    setOpen(true);
    if (conversationId) return;
    try {
      const list = await queryClient.fetchQuery({ queryKey: ["chat", "conversations"], queryFn: api.chatConversations });
      if (list.length > 0) {
        await openConversation(list[0].id);
      } else {
        newMutation.mutate();
      }
    } catch (err) {
      toast.error(err.message);
    }
  }

  // Tự cuộn xuống cuối khi có tin nhắn mới hoặc đang suy nghĩ.
  useEffect(() => {
    const el = scrollRef.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, [messages, askMutation.isPending]);

  function handleSend(event) {
    event.preventDefault();
    const text = input.trim();
    if (text.length < 5 || askMutation.isPending) return;
    setInput("");
    // Hiện câu hỏi trong đoạn chat ngay, rồi mới tới trạng thái suy nghĩ.
    setMessages((list) => [...list, { role: "user", content: text }]);
    askMutation.mutate(text);
  }

  if (!open) {
    return (
      <button
        type="button"
        onClick={startOpen}
        aria-label="Mở Poly AI"
        style={POLY_VIEW_TRANSITION}
        className="fixed bottom-6 right-6 isolate z-[9999] flex size-14 transform-gpu items-center justify-center rounded-full bg-zinc-900 text-white shadow-lg transition-transform hover:scale-105 dark:bg-zinc-100 dark:text-zinc-900"
      >
        <Bot className="size-6" />
      </button>
    );
  }

  return (
    <div
      role="dialog"
      aria-label="Poly AI"
      style={POLY_VIEW_TRANSITION}
      className="fixed bottom-6 right-6 isolate z-[9999] flex h-[34rem] w-[22rem] max-w-[calc(100vw-2rem)] transform-gpu flex-col overflow-hidden rounded-2xl border bg-background shadow-2xl"
    >
      <div className="flex items-center justify-between border-b px-4 py-3">
        <div className="flex items-center gap-2">
          {view === "history" && (
            <Button variant="ghost" size="sm" aria-label="Quay lại" onClick={() => setView("chat")}>
              <ArrowLeft className="size-4" />
            </Button>
          )}
          <span className="font-semibold">Poly AI</span>
        </div>
        <div className="flex items-center gap-1">
          {view === "chat" && (
            <>
              <Button variant="ghost" size="sm" aria-label="Lịch sử trò chuyện" onClick={() => setView("history")}>
                <History className="size-4" />
              </Button>
              <Button variant="ghost" size="sm" aria-label="Đoạn chat mới" onClick={() => newMutation.mutate()}>
                <SquarePen className="size-4" />
              </Button>
            </>
          )}
          <Button variant="ghost" size="sm" aria-label="Thu nhỏ" onClick={() => setOpen(false)}>
            <Minus className="size-4" />
          </Button>
        </div>
      </div>

      {view === "history" ? (
        <div className="flex-1 space-y-1 overflow-y-auto p-3">
          {historyQuery.isPending && <p className="text-sm text-muted-foreground">Đang tải…</p>}
          {(historyQuery.data ?? []).length === 0 && !historyQuery.isPending && (
            <p className="text-sm text-muted-foreground">Chưa có đoạn chat nào.</p>
          )}
          {(historyQuery.data ?? []).map((c) => (
            <div key={c.id} className="flex items-center gap-1 rounded-lg hover:bg-muted">
              <button
                type="button"
                onClick={() => openConversation(c.id)}
                className="min-w-0 flex-1 px-3 py-2 text-left text-sm"
              >
                <div className="truncate font-medium">{c.title}</div>
                <div className="text-xs text-muted-foreground">{formatDate(c.updated_at)}</div>
              </button>
              <Button
                variant="ghost"
                size="sm"
                aria-label={`Xoá đoạn chat ${c.title}`}
                disabled={deleteMutation.isPending}
                onClick={() => confirmDelete(c.id)}
              >
                <Trash2 className="size-4" />
              </Button>
            </div>
          ))}
        </div>
      ) : (
        <>
          <div ref={scrollRef} className="flex-1 space-y-3 overflow-y-auto p-4" aria-live="polite">
            {messages.map((m, i) => (
              <div
                key={i}
                className={m.role === "user" ? "ml-auto max-w-[85%] rounded-2xl bg-muted px-3 py-2 text-sm" : "max-w-[92%] text-sm"}
              >
                {m.role === "assistant" && m.animate ? <TypedAnswer text={m.content} /> : <p className="whitespace-pre-line">{m.content}</p>}
                {m.role === "assistant" && m.sources?.action && <LeaveDraftCard action={m.sources.action} />}
                {m.role === "assistant" && m.id && <FeedbackBar message={m} onRate={rate} />}
              </div>
            ))}
            {askMutation.isPending && <ThinkingBubble />}
          </div>
          <form onSubmit={handleSend} className="flex gap-2 border-t p-3">
            <Input
              value={input}
              onChange={(e) => setInput(e.target.value)}
              placeholder="Hỏi Poly AI…"
              aria-label="Nhập câu hỏi"
              maxLength={500}
            />
            <Button type="submit" size="sm" aria-label="Gửi" disabled={askMutation.isPending || input.trim().length < 5}>
              <Send className="size-4" />
            </Button>
          </form>
        </>
      )}
    </div>
  );
}
