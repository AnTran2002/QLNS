import { useEffect, useMemo, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Link, useNavigate, useSearchParams } from "react-router";
import { AnimatePresence, motion } from "motion/react";
import { FileUp, UsersRound } from "lucide-react";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import {
  EmployeeStatusBadge,
  EmptyState,
  ErrorState,
  LoadingState,
  PageHeader,
  PersonAvatar,
  SearchField,
  Segmented,
} from "@/components/app/kit";
import { Reveal, SPRING } from "@/components/app/motion";
import { api } from "@/lib/api";
import { useMeta } from "@/hooks/use-meta";
import { formatDate } from "@/lib/format";

const ALL = "__all__";

/** Trang Nhân viên chỉ xem: danh sách và phòng ban hiện tại. Thông tin hợp đồng và sửa hồ sơ nằm ở mục Hợp đồng. */
export default function EmployeesPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const navigate = useNavigate();
  const { data: employees = [], isPending, error, refetch } = useQuery({ queryKey: ["employees"], queryFn: api.employees });
  const { employeeStatuses } = useMeta();

  const [query, setQuery] = useState("");
  const [department, setDepartment] = useState(ALL);
  const [status, setStatus] = useState(ALL);

  // ?moi=1 → không tạo nhân viên trực tiếp · ?xem=<id> → chuyển sang chi tiết hợp đồng của nhân viên đó
  useEffect(() => {
    if (searchParams.get("moi") === "1") {
      setSearchParams({}, { replace: true });
      navigate("/nhan-su/ho-so-hop-dong", { replace: true });
      return;
    }
    const viewId = searchParams.get("xem");
    if (viewId) navigate(`/nhan-su/hop-dong?xem=${viewId}`, { replace: true });
  }, [searchParams, setSearchParams, navigate]);

  const departments = useMemo(() => [...new Set(employees.map((e) => e.department))].sort((a, b) => a.localeCompare(b, "vi")), [employees]);

  const counts = useMemo(
    () => Object.fromEntries(employeeStatuses.map((s) => [s, employees.filter((e) => e.status === s).length])),
    [employees, employeeStatuses],
  );

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    return employees.filter((e) => {
      if (department !== ALL && e.department !== department) return false;
      if (status !== ALL && e.status !== status) return false;
      if (!q) return true;
      return [e.full_name, e.employee_code, e.email, e.position].some((v) => String(v).toLowerCase().includes(q));
    });
  }, [employees, query, department, status]);

  const statusOptions = [
    { value: ALL, label: "Tất cả", count: employees.length },
    ...employeeStatuses.map((s) => ({ value: s, label: s, count: counts[s] })),
  ];

  return (
    <div className="space-y-10">
      <PageHeader
        eyebrow="Nhân sự"
        title="Nhân viên"
        description="Toàn bộ hồ sơ trong bảng users, kèm hợp đồng mới nhất của từng người. Tài khoản mới chỉ được tạo khi duyệt hồ sơ hợp đồng hợp lệ."
        actions={
          <Button asChild>
            <Link to="/nhan-su/ho-so-hop-dong"><FileUp /> Thêm nhân viên qua hợp đồng</Link>
          </Button>
        }
      />

      <Reveal delay={120}>
        <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
          <SearchField
            value={query}
            onChange={setQuery}
            placeholder="Tìm theo tên, mã, email, chức danh"
            label="Tìm nhân viên"
            className="flex-1"
          />
          <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
            <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
              <Segmented value={status} onValueChange={setStatus} options={statusOptions} label="Lọc trạng thái" className="w-max" />
            </div>
            <Select value={department} onValueChange={setDepartment}>
              <SelectTrigger size="sm" className="w-full sm:w-44" aria-label="Lọc phòng ban"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value={ALL}>Mọi phòng ban</SelectItem>
                {departments.map((d) => <SelectItem key={d} value={d}>{d}</SelectItem>)}
              </SelectContent>
            </Select>
          </div>
        </div>
      </Reveal>

      {error ? (
        <ErrorState error={error} onRetry={refetch} />
      ) : isPending ? (
        <LoadingState rows={5} />
      ) : filtered.length === 0 ? (
        <EmptyState
          icon={UsersRound}
          title={employees.length ? "Không có nhân viên phù hợp" : "Chưa có nhân viên"}
          description={employees.length ? "Thử đổi từ khoá hoặc bộ lọc." : "Nhân viên được tạo khi duyệt hồ sơ hợp đồng trong mục Hồ sơ hợp đồng."}
        />
      ) : (
        <Reveal delay={180}>
          <div className="card overflow-hidden">
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Nhân viên</TableHead>
                  <TableHead className="hidden md:table-cell">Phòng ban</TableHead>
                  <TableHead className="hidden lg:table-cell">Ngày vào</TableHead>
                  <TableHead className="hidden xl:table-cell">Hợp đồng gần nhất</TableHead>
                  <TableHead>Trạng thái</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <AnimatePresence initial={false} mode="popLayout">
                  {filtered.map((e, i) => (
                    <motion.tr
                      key={e.id}
                      layout="position"
                      initial={{ opacity: 0, y: 8 }}
                      animate={{ opacity: 1, y: 0, transition: { ...SPRING, delay: Math.min(i, 12) * 0.025 } }}
                      exit={{ opacity: 0, transition: { duration: 0.15 } }}
                      transition={SPRING}
                      data-slot="table-row"
                      className="border-b border-border/60 transition-colors duration-200 hover:bg-muted/60"
                    >
                      <TableCell>
                        <div className="flex items-center gap-3">
                          <PersonAvatar name={e.full_name} seed={e.employee_code} src={e.avatar} size="sm" />
                          <span className="grid min-w-0">
                            <span className="text-[15px] font-medium text-foreground max-sm:whitespace-normal">{e.full_name}</span>
                            <span className="text-[13px] text-muted-foreground max-sm:whitespace-normal">
                              <span className="font-mono text-[12px]">{e.employee_code}</span> · {e.position}
                            </span>
                            <span className="truncate text-[12px] text-muted-foreground">{e.email || "Chưa cập nhật email"}</span>
                          </span>
                        </div>
                      </TableCell>
                      <TableCell className="hidden text-foreground/85 md:table-cell">{e.department}</TableCell>
                      <TableCell className="tabular hidden text-foreground/85 lg:table-cell">{formatDate(e.joined_at)}</TableCell>
                      <TableCell className="hidden xl:table-cell">
                        {e.contract_id ? (
                          <span className="grid gap-0.5">
                            <span className="text-foreground/85">
                              {e.contract_type === "INDEFINITE"
                                ? "Không xác định thời hạn"
                                : e.contract_type === "FIXED_TERM"
                                  ? "Xác định thời hạn"
                                  : "Hợp đồng"}
                            </span>
                            <span className="text-[12px] text-muted-foreground">
                              {e.contract_number ? `${e.contract_number} · ` : ""}
                              {formatDate(e.start_date)} – {e.end_date ? formatDate(e.end_date) : e.contract_type === "INDEFINITE" ? "Không thời hạn" : "Chưa cập nhật"}
                            </span>
                          </span>
                        ) : (
                          <span className="text-muted-foreground">Chưa có hợp đồng</span>
                        )}
                      </TableCell>
                      <TableCell><EmployeeStatusBadge status={e.status} /></TableCell>
                    </motion.tr>
                  ))}
                </AnimatePresence>
              </TableBody>
            </Table>
            <p className="border-t border-border/60 px-5 py-3 text-[13px] text-muted-foreground">
              Hiển thị <span className="tabular text-foreground">{filtered.length}</span> / {employees.length} nhân viên
            </p>
          </div>
        </Reveal>
      )}

    </div>
  );
}
