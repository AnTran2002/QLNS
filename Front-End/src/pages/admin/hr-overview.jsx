import { useMemo } from "react";
import { Link } from "react-router";
import { useQuery } from "@tanstack/react-query";
import { Cell, Pie, PieChart } from "recharts";
import { ArrowRight, FileStack, Plane, UserX, Users } from "lucide-react";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { KpiCard } from "@/components/admin/kpi-card";
import { DOCUMENT_STATUS, StatusBadge } from "@/components/app/contract";
import { ErrorState, LoadingState, PersonAvatar } from "@/components/app/kit";
import { Reveal } from "@/components/app/motion";
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { ChartContainer, ChartTooltip, ChartTooltipContent } from "@/components/ui/chart";
import { Meter } from "@/components/ui/meter";
import { useMeta } from "@/hooks/use-meta";
import { api } from "@/lib/api";
import { formatDate, formatNumber } from "@/lib/format";
import { groupByDepartment } from "@/lib/hr";
import { LEAVE_TYPES, formatRange } from "@/lib/leave";

const todayLabel = new Intl.DateTimeFormat("vi-VN", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
const DONUT_COLORS = ["var(--chart-1)", "var(--chart-2)", "var(--chart-3)", "var(--chart-4)", "var(--chart-5)"];
const RECENT_DAYS = 30;
const LIST_SIZE = 5;

/** Đơn/hồ sơ/nhân viên cần HR xử lý — hiển thị dạng danh sách rút gọn. */
function ListCard({ title, description, to, linkLabel, empty, children }) {
  return (
    <Card className="h-full gap-2 pb-2">
      <CardHeader>
        <CardTitle>{title}</CardTitle>
        <CardDescription>{description}</CardDescription>
        {to && (
          <CardAction>
            <Button variant="ghost" size="sm" asChild>
              <Link to={to}>
                {linkLabel} <ArrowRight />
              </Link>
            </Button>
          </CardAction>
        )}
      </CardHeader>
      <CardContent className="px-2 sm:px-3">
        {empty ? (
          <p className="py-8 text-center text-[13px] text-muted-foreground">{empty}</p>
        ) : (
          <ul className="divide-y divide-border/60">{children}</ul>
        )}
      </CardContent>
    </Card>
  );
}

function StatusDonut({ employees }) {
  const { employeeStatuses } = useMeta();
  const statuses = employeeStatuses.length ? employeeStatuses : [...new Set(employees.map((e) => e.status).filter(Boolean))];
  const data = statuses.map((s, i) => ({
    status: s,
    value: employees.filter((e) => e.status === s).length,
    fill: DONUT_COLORS[i % DONUT_COLORS.length],
  }));
  const config = Object.fromEntries(data.map((d) => [d.status, { label: d.status, color: d.fill }]));
  const total = employees.length;

  return (
    <Card className="h-full gap-4">
      <CardHeader>
        <CardTitle>Trạng thái nhân sự</CardTitle>
        <CardDescription>Theo cột users.status</CardDescription>
      </CardHeader>
      <CardContent className="flex flex-1 flex-col justify-center gap-5">
        <div className="relative mx-auto aspect-square w-full max-w-50">
          <ChartContainer config={config} className="aspect-square h-full w-full">
            <PieChart>
              <ChartTooltip content={<ChartTooltipContent hideLabel nameKey="status" valueFormatter={(v) => `${v} người`} />} />
              <Pie
                data={data}
                dataKey="value"
                nameKey="status"
                innerRadius="68%"
                outerRadius="100%"
                paddingAngle={2}
                cornerRadius={4}
                stroke="var(--card)"
                strokeWidth={2}
              >
                {data.map((d) => (
                  <Cell key={d.status} fill={d.fill} />
                ))}
              </Pie>
            </PieChart>
          </ChartContainer>
          <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
            <span className="font-display text-[30px] leading-none font-semibold tracking-[-0.03em] tabular-nums">{total}</span>
            <span className="mt-1 text-[12px] text-muted-foreground">nhân sự</span>
          </div>
        </div>
        <ul className="grid gap-2 text-[13px]">
          {data.map((d) => (
            <li key={d.status} className="flex items-center gap-2">
              <span className="size-2.5 shrink-0 rounded-[3px]" style={{ background: d.fill }} aria-hidden="true" />
              <span className="flex-1 text-muted-foreground">{d.status}</span>
              <span className="font-medium tabular-nums">{d.value}</span>
              <span className="w-10 text-right text-muted-foreground tabular-nums">{total ? Math.round((d.value / total) * 100) : 0}%</span>
            </li>
          ))}
        </ul>
      </CardContent>
    </Card>
  );
}

function DepartmentHeadcount({ employees }) {
  const rows = useMemo(
    () =>
      groupByDepartment(employees)
        .map((d) => ({ name: d.name, members: d.members.length }))
        .sort((a, b) => b.members - a.members),
    [employees],
  );
  const max = Math.max(1, ...rows.map((r) => r.members));

  return (
    <Card className="h-full gap-4">
      <CardHeader>
        <CardTitle>Nhân sự theo phòng ban</CardTitle>
        <CardDescription>{rows.length} phòng ban · đếm theo users.department</CardDescription>
      </CardHeader>
      <CardContent>
        {rows.length === 0 ? (
          <p className="py-10 text-center text-[13px] text-muted-foreground">Chưa có nhân viên.</p>
        ) : (
          <ul className="grid gap-4">
            {rows.map((r) => (
              <li key={r.name} className="space-y-1.5">
                <div className="flex items-baseline justify-between gap-2 text-[13px]">
                  <span className="truncate font-medium">{r.name}</span>
                  <span className="shrink-0 tabular-nums text-muted-foreground">{formatNumber(r.members)} người</span>
                </div>
                <Meter value={(r.members / max) * 100} className="h-1.5" label={`${r.name}: ${r.members} người`} />
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}

export default function HrOverview() {
  const employeesQuery = useQuery({ queryKey: ["employees"], queryFn: api.employees });
  const leaveQuery = useQuery({ queryKey: ["leave-requests", "PENDING"], queryFn: () => api.leaveRequests("PENDING") });
  const docsQuery = useQuery({
    queryKey: ["contract-documents", "PENDING_REVIEW"],
    queryFn: () => api.contractDocuments("PENDING_REVIEW"),
  });

  const employees = useMemo(() => employeesQuery.data ?? [], [employeesQuery.data]);
  const pendingLeave = leaveQuery.data?.requests ?? [];
  const leaveAvailable = leaveQuery.data?.available !== false;
  const pendingDocs = docsQuery.data ?? [];

  const stats = useMemo(() => {
    const hasContract = (e) => Boolean(e.contract_id) || e.base_salary > 0;
    const cutoff = Date.now() - RECENT_DAYS * 24 * 60 * 60 * 1000;
    return {
      active: employees.filter((e) => e.status === "Nhân viên chính thức").length,
      probation: employees.filter((e) => e.status === "Thử việc").length,
      missing: employees.filter((e) => !hasContract(e)),
      recent: employees
        .filter((e) => new Date(e.joined_at).getTime() >= cutoff)
        .sort((a, b) => String(b.joined_at).localeCompare(String(a.joined_at))),
    };
  }, [employees]);

  const queries = [employeesQuery, leaveQuery, docsQuery];
  if (queries.some((q) => q.isLoading)) return <LoadingState rows={4} />;
  const failed = queries.find((q) => q.error);
  if (failed) {
    return <ErrorState error={failed.error} onRetry={() => queries.forEach((q) => q.refetch())} />;
  }

  return (
    <div className="space-y-6">
      <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <Reveal offset={8}>
          <div className="space-y-1">
            <p className="text-[13px] text-muted-foreground first-letter:uppercase">{todayLabel.format(new Date())}</p>
            <h1 className="page-title">Tổng quan nhân sự</h1>
            <p className="text-[14px] text-muted-foreground">Nhân viên, đơn nghỉ phép và hồ sơ hợp đồng cần xử lý — số liệu đọc trực tiếp từ CSDL qlns.</p>
          </div>
        </Reveal>
        <Reveal delay={80} offset={8}>
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" size="sm" asChild>
              <Link to="/nhan-su/nghi-phep">
                <Plane /> Duyệt nghỉ phép
              </Link>
            </Button>
            <Button size="sm" asChild>
              <Link to="/nhan-su/ho-so-hop-dong">
                <FileStack /> Hồ sơ hợp đồng
              </Link>
            </Button>
          </div>
        </Reveal>
      </header>

      <section aria-label="Chỉ số chính" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Reveal offset={14} className="h-full">
          <KpiCard
            label="Tổng nhân sự"
            icon={Users}
            value={formatNumber(employees.length)}
            footer={`${stats.active} đang làm · ${stats.probation} thử việc`}
            hint="Bảng users (mọi vai trò)"
          />
        </Reveal>
        <Reveal delay={60} offset={14} className="h-full">
          <KpiCard
            label="Đơn nghỉ chờ duyệt"
            icon={Plane}
            value={leaveAvailable ? formatNumber(pendingLeave.length) : "—"}
            footer={leaveAvailable ? "Đơn ở trạng thái PENDING" : "Chưa có bảng nghỉ phép"}
            hint={
              <Link to="/nhan-su/nghi-phep" className="inline-flex items-center gap-1 text-primary hover:underline">
                Xem và duyệt đơn <ArrowRight className="size-3.5" />
              </Link>
            }
          />
        </Reveal>
        <Reveal delay={120} offset={14} className="h-full">
          <KpiCard
            label="Hồ sơ hợp đồng chờ kiểm tra"
            icon={FileStack}
            value={formatNumber(pendingDocs.length)}
            footer={`${pendingDocs.filter((d) => !d.has_scan).length} chưa có bản scan`}
            hint={
              <Link to="/nhan-su/ho-so-hop-dong" className="inline-flex items-center gap-1 text-primary hover:underline">
                Kiểm tra hồ sơ <ArrowRight className="size-3.5" />
              </Link>
            }
          />
        </Reveal>
        <Reveal delay={180} offset={14} className="h-full">
          <KpiCard
            label="Chưa có hợp đồng"
            icon={UserX}
            value={formatNumber(stats.missing.length)}
            footer={stats.missing.length ? "Cần lập hợp đồng để tính lương" : "Tất cả nhân viên đã có hợp đồng"}
            hint={
              <Link to="/nhan-su/hop-dong" className="inline-flex items-center gap-1 text-primary hover:underline">
                Xem hợp đồng <ArrowRight className="size-3.5" />
              </Link>
            }
          />
        </Reveal>
      </section>

      <section className="grid grid-cols-1 gap-4 lg:grid-cols-3 *:min-w-0">
        <Reveal delay={120} offset={14} className="h-full">
          <StatusDonut employees={employees} />
        </Reveal>
        <Reveal delay={180} offset={14} className="h-full lg:col-span-2">
          <DepartmentHeadcount employees={employees} />
        </Reveal>
      </section>

      <section className="grid grid-cols-1 gap-4 lg:grid-cols-3 *:min-w-0">
        <Reveal offset={14} className="h-full lg:col-span-2">
          <ListCard
            title="Đơn nghỉ chờ duyệt"
            description={leaveAvailable ? `${pendingLeave.length} đơn đang chờ quyết định` : "Chưa có bảng nghỉ phép (chạy migration 005)"}
            to="/nhan-su/nghi-phep"
            linkLabel="Tất cả đơn"
            empty={!leaveAvailable ? null : pendingLeave.length === 0 ? "Không có đơn nghỉ nào chờ duyệt." : null}
          >
            {pendingLeave.slice(0, LIST_SIZE).map((r) => (
              <li key={r.id} className="flex items-center gap-3 px-3 py-3">
                <PersonAvatar name={r.full_name} seed={r.employee_code} src={r.avatar} size="sm" />
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[14px] font-medium">{r.full_name}</p>
                  <p className="truncate text-[12.5px] text-muted-foreground">
                    {LEAVE_TYPES[r.type]?.label ?? r.type} · {formatRange(r.start_date, r.end_date)}
                  </p>
                </div>
                <span className="shrink-0 text-[13px] font-medium tabular-nums">{formatNumber(r.days)} ngày</span>
              </li>
            ))}
          </ListCard>
        </Reveal>

        <Reveal delay={60} offset={14} className="h-full">
          <ListCard
            title="Hồ sơ hợp đồng chờ duyệt"
            description="Đối chiếu với bản scan rồi duyệt để tạo tài khoản"
            to="/nhan-su/ho-so-hop-dong"
            linkLabel="Mở hồ sơ"
            empty={pendingDocs.length === 0 ? "Không có hồ sơ nào chờ kiểm tra." : null}
          >
            {pendingDocs.slice(0, LIST_SIZE).map((d) => (
              <li key={d.id} className="flex items-center gap-3 px-3 py-3">
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[14px] font-medium">{d.full_name ?? d.original_filename}</p>
                  <p className="truncate text-[12.5px] text-muted-foreground">
                    {d.contract_number ?? "Chưa có số hợp đồng"} · {d.uploader_name ?? "—"}
                  </p>
                </div>
                <StatusBadge map={DOCUMENT_STATUS} status={d.status} />
              </li>
            ))}
          </ListCard>
        </Reveal>
      </section>

      <section className="grid grid-cols-1 gap-4 lg:grid-cols-2 *:min-w-0">
        <Reveal offset={14} className="h-full">
          <ListCard
            title="Nhân viên chưa có hợp đồng"
            description="Không có hợp đồng hiện hành hoặc lương cơ bản = 0"
            to="/nhan-su/hop-dong"
            linkLabel="Hợp đồng"
            empty={stats.missing.length === 0 ? "Tất cả nhân viên đã có hợp đồng." : null}
          >
            {stats.missing.slice(0, LIST_SIZE).map((e) => (
              <li key={e.id} className="flex items-center gap-3 px-3 py-3">
                <PersonAvatar name={e.full_name} seed={e.employee_code} src={e.avatar} size="sm" />
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[14px] font-medium">{e.full_name}</p>
                  <p className="truncate text-[12.5px] text-muted-foreground">
                    {e.position} · {e.department}
                  </p>
                </div>
              </li>
            ))}
          </ListCard>
        </Reveal>

        <Reveal delay={60} offset={14} className="h-full">
          <ListCard
            title="Nhân viên mới"
            description={`Vào làm trong ${RECENT_DAYS} ngày gần đây`}
            to="/nhan-su/nhan-vien"
            linkLabel="Danh sách"
            empty={stats.recent.length === 0 ? "Không có nhân viên mới trong thời gian này." : null}
          >
            {stats.recent.slice(0, LIST_SIZE).map((e) => (
              <li key={e.id} className="flex items-center gap-3 px-3 py-3">
                <PersonAvatar name={e.full_name} seed={e.employee_code} src={e.avatar} size="sm" />
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[14px] font-medium">{e.full_name}</p>
                  <p className="truncate text-[12.5px] text-muted-foreground">
                    {e.position} · {e.department}
                  </p>
                </div>
                <span className="shrink-0 text-[13px] tabular-nums text-muted-foreground">{formatDate(e.joined_at)}</span>
              </li>
            ))}
          </ListCard>
        </Reveal>
      </section>
    </div>
  );
}
