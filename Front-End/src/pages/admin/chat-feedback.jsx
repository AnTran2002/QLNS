import { useQuery, useQueryClient } from "@tanstack/react-query";
import { RotateCcw } from "lucide-react";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { EmptyState, ErrorState, LoadingState, PageHeader } from "@/components/app/kit";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { api } from "@/lib/api";

/** Tên hiển thị cho đường xử lý của Poly AI (khớp với giá trị lưu trên máy chủ). */
export const ROUTE_LABELS = {
  smalltalk: "Xã giao",
  action: "Soạn đơn nghỉ",
  template: "Mẫu nội bộ (dữ liệu cá nhân)",
  ai: "AI phân loại",
  policy: "Tài liệu chính sách",
  khác: "Khác",
};

/** Tỉ lệ 👎 trên tổng số phản hồi (làm tròn phần trăm), 0 nếu chưa có phản hồi. */
export function downRate(up, down) {
  const total = up + down;
  return total === 0 ? 0 : Math.round((down / total) * 100);
}

function IndexStatus({ status }) {
  if (!status) return null;
  if (status.fresh) {
    return <Badge variant="secondary">Chỉ mục tài liệu khớp với SRS và README</Badge>;
  }
  return (
    <div className="space-y-1">
      <Badge variant="destructive">Chỉ mục tài liệu đã cũ</Badge>
      <p className="text-sm text-muted-foreground">
        Câu hỏi chính sách đang tìm theo từ khoá. Chạy <code>php Back-End/database/build_policy_index.php</code> để cập nhật.
      </p>
    </div>
  );
}

export default function ChatFeedbackPage() {
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ["chat", "feedback-report"], queryFn: api.chatFeedbackReport });

  if (query.isPending) return <LoadingState />;
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />;

  const { by_route: byRoute = [], recent_down_policy: recentDown = [], policy_index: policyIndex } = query.data;
  const totalUp = byRoute.reduce((sum, r) => sum + r.up, 0);
  const totalDown = byRoute.reduce((sum, r) => sum + r.down, 0);

  return (
    <div className="space-y-6">
      <PageHeader
        eyebrow="Trợ lý"
        title="Phản hồi Poly AI"
        description="Nhân viên bấm 👍 hoặc 👎 dưới câu trả lời. Số liệu không có tên người hỏi."
        actions={
          <Button
            variant="outline"
            size="sm"
            onClick={() => queryClient.invalidateQueries({ queryKey: ["chat", "feedback-report"] })}
          >
            <RotateCcw className="size-4" /> Làm mới
          </Button>
        }
      />

      <div className="grid gap-4 md:grid-cols-3">
        <Card>
          <CardHeader>
            <CardDescription>Số 👍</CardDescription>
            <CardTitle className="text-3xl">{totalUp}</CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader>
            <CardDescription>Số 👎</CardDescription>
            <CardTitle className="text-3xl">{totalDown}</CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader>
            <CardDescription>Tỉ lệ 👎</CardDescription>
            <CardTitle className="text-3xl">{downRate(totalUp, totalDown)}%</CardTitle>
          </CardHeader>
          <CardContent>
            <IndexStatus status={policyIndex} />
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle>Theo đường xử lý</CardTitle>
          <CardDescription>Đường nào nhiều 👎 nhất là đường cần xem lại trước.</CardDescription>
        </CardHeader>
        <CardContent>
          {byRoute.length === 0 ? (
            <EmptyState title="Chưa có phản hồi nào" description="Số liệu xuất hiện khi nhân viên bấm 👍 hoặc 👎." />
          ) : (
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Đường xử lý</TableHead>
                  <TableHead className="text-right">👍</TableHead>
                  <TableHead className="text-right">👎</TableHead>
                  <TableHead className="text-right">Tỉ lệ 👎</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {byRoute.map((r) => (
                  <TableRow key={r.route}>
                    <TableCell>{ROUTE_LABELS[r.route] ?? ROUTE_LABELS.khác}</TableCell>
                    <TableCell className="text-right tabular-nums">{r.up}</TableCell>
                    <TableCell className="text-right tabular-nums">{r.down}</TableCell>
                    <TableCell className="text-right tabular-nums">{downRate(r.up, r.down)}%</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Câu hỏi chính sách bị 👎 gần đây</CardTitle>
          <CardDescription>
            Chỉ gồm câu hỏi theo tài liệu và AI. Câu hỏi về dữ liệu cá nhân không hiện ở đây để bảo vệ thông tin của từng người.
          </CardDescription>
        </CardHeader>
        <CardContent>
          {recentDown.length === 0 ? (
            <EmptyState title="Không có câu hỏi nào bị 👎" description="Mọi câu trả lời theo tài liệu gần đây đều được đánh giá hữu ích." />
          ) : (
            <ul className="divide-y">
              {recentDown.map((item, index) => (
                <li key={index} className="flex flex-col gap-1 py-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                  <span className="text-sm">{item.question || "(không rõ câu hỏi)"}</span>
                  {item.intent && <Badge variant="outline">{item.intent}</Badge>}
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
