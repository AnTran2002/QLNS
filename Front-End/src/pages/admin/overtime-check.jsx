import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Clock, RefreshCw } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { EmptyState, FormError, LoadingState } from "@/components/app/kit";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { api } from "@/lib/api";
import { formatDate, formatPeriod } from "@/lib/format";

export const OT_REASON_MIN = 10;
export const OT_REASON_MAX = 500;

/** Khớp PayrollChangePolicy::validateReason ở backend. */
export function otReasonError(text) {
  const length = text.trim().length;
  return length < OT_REASON_MIN || length > OT_REASON_MAX ? `Lý do cần từ ${OT_REASON_MIN} đến ${OT_REASON_MAX} ký tự` : "";
}

/**
 * Đối chiếu giờ OT đã lưu với phiếu làm thêm đã duyệt.
 * Chỉ áp dụng được cho kỳ đang nháp; kỳ đã chi trả chỉ xem (FR-06.8, FR-10.5).
 */
export function OvertimeCheckSection({ period }) {
  const queryClient = useQueryClient();
  const [reason, setReason] = useState("");
  const [error, setError] = useState("");
  const editable = period?.status === "DRAFT";

  const query = useQuery({
    queryKey: ["payroll", "overtime-check", period?.id],
    queryFn: () => api.overtimeCheck(period.id),
    enabled: Boolean(period?.id),
  });
  const data = query.data;
  const mismatches = data?.mismatches ?? [];
  const overLimit = data?.over_monthly_limit ?? [];

  const mutation = useMutation({
    mutationFn: () => api.applyOvertimeCorrection({ period_id: period.id, reason: reason.trim() }),
    onSuccess: (res) => {
      toast.success(`Đã điều chỉnh ${res.updated_count} dòng OT. Hãy chạy lại bảng lương.`);
      setReason("");
      setError("");
      queryClient.invalidateQueries({ queryKey: ["payroll", "overtime-check", period.id] });
      queryClient.invalidateQueries({ queryKey: ["payroll", "extras", period.id] });
    },
    onError: (err) => setError(err.message),
  });

  function handleApply(event) {
    event.preventDefault();
    setError("");
    const msg = otReasonError(reason);
    if (msg) return setError(msg);
    if (!window.confirm(`Áp dụng ${mismatches.length} điều chỉnh giờ OT theo phiếu đã duyệt? Thao tác được ghi nhật ký.`)) return;
    mutation.mutate();
  }

  return (
    <section aria-labelledby="ot-check-title" className="card space-y-4 p-5 md:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 id="ot-check-title" className="flex items-center gap-2 font-display text-[18px] font-semibold tracking-[-0.02em]">
            <Clock className="size-4" /> Đối chiếu giờ OT với phiếu làm thêm đã duyệt
          </h2>
          <p className="text-[13px] text-muted-foreground">
            Chỉ giờ trên phiếu làm thêm đã được Nhân sự duyệt mới được tính OT. Giờ ở lại công ty không có phiếu duyệt được đưa về 0.
            Nhân viên tạo phiếu ở mục Làm thêm giờ; Nhân sự duyệt ở khu vực Nhân sự.
          </p>
        </div>
        <Button variant="outline" size="sm" onClick={() => query.refetch()} disabled={query.isFetching}>
          <RefreshCw /> Đối chiếu lại
        </Button>
      </div>

      {query.isPending ? (
        <LoadingState rows={2} />
      ) : query.error ? (
        <FormError message={query.error.message} />
      ) : (
        <>
          {overLimit.length > 0 && (
            <p role="alert" className="rounded-xl bg-destructive/8 px-4 py-3 text-[14px] text-destructive">
              {overLimit.length} nhân viên vượt {data.monthly_limit} giờ OT trong tháng. Hệ thống không tự áp dụng khi còn vượt giới hạn.
            </p>
          )}
          <p className="text-[13px] text-foreground/85">
            Dòng cần điều chỉnh: <strong>{mismatches.length}</strong>
          </p>

          {mismatches.length === 0 ? (
            <EmptyState title="Giờ OT đã khớp với phiếu đã duyệt" description="Không có dòng nào cần điều chỉnh." />
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Nhân viên</TableHead>
                  <TableHead>Ngày</TableHead>
                  <TableHead>Giờ ra thực tế</TableHead>
                  <TableHead className="text-right">OT đang lưu</TableHead>
                  <TableHead className="text-right">OT theo phiếu đã duyệt</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {mismatches.map((m) => (
                  <TableRow key={m.id}>
                    <TableCell>
                      <span className="font-medium">{m.full_name}</span>{" "}
                      <span className="font-mono text-[12px] text-muted-foreground">{m.employee_code}</span>
                    </TableCell>
                    <TableCell>{formatDate(m.work_date)}</TableCell>
                    <TableCell className="tabular">{String(m.check_out).slice(0, 5)}</TableCell>
                    <TableCell className="tabular text-right">{Number(m.ot_hours).toFixed(2)} giờ</TableCell>
                    <TableCell className="tabular text-right font-medium">{Number(m.expected_ot_hours).toFixed(2)} giờ</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}

          {editable ? (
            mismatches.length > 0 && (
              <form className="grid gap-3" onSubmit={handleApply}>
                <div className="grid gap-2">
                  <Label htmlFor="ot-reason">Lý do điều chỉnh</Label>
                  <Textarea
                    id="ot-reason"
                    rows={2}
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    placeholder={`Từ ${OT_REASON_MIN} đến ${OT_REASON_MAX} ký tự`}
                  />
                </div>
                <FormError message={error} />
                <div>
                  <Button type="submit" disabled={mutation.isPending || overLimit.length > 0}>
                    {mutation.isPending ? "Đang áp dụng…" : `Áp dụng ${mismatches.length} điều chỉnh`}
                  </Button>
                </div>
              </form>
            )
          ) : (
            <p className="rounded-xl bg-muted/60 px-4 py-3 text-[13px] text-muted-foreground">
              Kỳ {formatPeriod(period?.month_year)} đã khóa hoặc đã chi trả nên không sửa dữ liệu công/OT. Chênh lệch phải xử lý bằng khoản sửa sai ở kỳ đang nháp.
            </p>
          )}
        </>
      )}
    </section>
  );
}
