import { lazy, Suspense } from "react";
import { BrowserRouter, Navigate, Route, Routes, useLocation } from "react-router";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { MotionConfig } from "motion/react";
import {
  Bell,
  Building2,
  Briefcase,
  ScanFace,
  Wifi,
  Clock,
  CalendarCheck,
  ClipboardList,
  FileSignature,
  FileStack,
  FileText,
  LayoutDashboard,
  Plane,
  UserRound,
  Users,
  UsersRound,
  MessageSquareText,
  Wallet,
} from "lucide-react";
import { ShimmeringText } from "@/components/animate-ui/primitives/texts/shimmering";
import { AdminShell } from "@/components/admin/admin-shell";
import { BrandMark } from "@/components/app/brand";
import { ErrorState } from "@/components/app/kit";
import { Toaster } from "@/components/app/toaster";
import { AuthProvider, hasRole, homeFor, useAuth } from "@/hooks/use-auth";
import { ThemeProvider } from "@/hooks/use-theme";
import LoginPage from "@/pages/login";
import ChangePasswordPage from "@/pages/change-password";
import EmployeeOvertimePage from "@/pages/employee/overtime";
import OvertimeReviewPage from "@/pages/admin/overtime-review";
import RemoteWorkPage from "@/pages/employee/remote-work";
import RemoteReviewPage from "@/pages/admin/remote-review";
import OfficeNetworksPage from "@/pages/admin/office-networks";
import ChatFeedbackPage from "@/pages/admin/chat-feedback";
import FaceAttendancePage from "@/pages/employee/face-attendance";

// Mỗi trang tách thành chunk riêng để chỉ tải khi người dùng mở khu vực tương ứng.
const EmployeesPage = lazy(() => import("@/pages/admin/employees"));
const DepartmentsPage = lazy(() => import("@/pages/admin/departments"));
const ContractsPage = lazy(() => import("@/pages/admin/contracts"));
const PayrollPage = lazy(() => import("@/pages/admin/payroll"));
const AttendancePage = lazy(() => import("@/pages/admin/attendance"));
const LeaveRequestsPage = lazy(() => import("@/pages/admin/leave"));
const EmployeeOverview = lazy(() => import("@/pages/employee/overview"));
const EmployeeProfile = lazy(() => import("@/pages/employee/profile"));
const EmployeePayslips = lazy(() => import("@/pages/employee/payslips"));
const EmployeeAttendance = lazy(() => import("@/pages/employee/attendance"));
const EmployeeTeam = lazy(() => import("@/pages/employee/team"));
const EmployeeNotifications = lazy(() => import("@/pages/employee/notifications"));
const EmployeeLeave = lazy(() => import("@/pages/employee/leave"));
import PolyAssistant from "@/components/chat/poly-assistant";
const ContractDocumentsPage = lazy(() => import("@/pages/admin/contract-documents"));
const HrOverviewPage = lazy(() => import("@/pages/admin/hr-overview"));
const AccountantOverviewPage = lazy(() => import("@/pages/admin/accountant-overview"));

const HR_NAV = [
  {
    label: "Nhân sự",
    items: [
      { to: "/nhan-su", label: "Tổng quan", icon: LayoutDashboard, end: true },
      {
        label: "Hợp đồng & hồ sơ",
        icon: FileSignature,
        children: [
          { to: "/nhan-su/hop-dong", label: "Hợp đồng", icon: FileSignature },
          { to: "/nhan-su/ho-so-hop-dong", label: "Hồ sơ", icon: FileStack },
        ],
      },
      { to: "/nhan-su/nhan-vien", label: "Nhân viên", icon: Users },
      { to: "/nhan-su/phong-ban", label: "Phòng ban", icon: Building2 },
    ],
  },
  {
    label: "Chấm công & thời gian",
    items: [
      { to: "/nhan-su/nghi-phep", label: "Nghỉ phép", icon: Plane },
      { to: "/nhan-su/lam-them", label: "Làm thêm giờ", icon: Clock },
      { to: "/nhan-su/tu-xa", label: "Từ xa & công tác", icon: Briefcase },
      { to: "/nhan-su/mang-van-phong", label: "Mạng văn phòng", icon: Wifi },
    ],
  },
  {
    label: "Trợ lý",
    items: [{ to: "/nhan-su/phan-hoi-poly", label: "Phản hồi Poly AI", icon: MessageSquareText }],
  },
];

const ACCOUNTANT_NAV = [
  {
    label: "Tiền lương",
    items: [
      { to: "/ke-toan", label: "Tổng quan", icon: LayoutDashboard, end: true },
      { to: "/ke-toan/cham-cong", label: "Chấm công & OT", icon: ClipboardList },
      { to: "/ke-toan/bang-luong", label: "Bảng lương", icon: Wallet },
    ],
  },
];

const EMPLOYEE_NAV = [
  {
    label: "Cá nhân",
    items: [
      { to: "/nhan-vien", label: "Tổng quan", icon: LayoutDashboard, end: true },
      { to: "/nhan-vien/ho-so", label: "Hồ sơ", icon: UserRound },
      { to: "/nhan-vien/phieu-luong", label: "Phiếu lương", icon: FileText },
      { to: "/nhan-vien/dong-nghiep", label: "Đồng nghiệp", icon: UsersRound },
      { to: "/nhan-vien/thong-bao", label: "Thông báo", icon: Bell },
    ],
  },
  {
    label: "Chấm công & thời gian",
    items: [
      { to: "/nhan-vien/cham-cong", label: "Chấm công", icon: CalendarCheck },
      { to: "/nhan-vien/cham-cong-khuon-mat", label: "Chấm công khuôn mặt", icon: ScanFace },
      { to: "/nhan-vien/lam-them", label: "Làm thêm giờ", icon: Clock },
      { to: "/nhan-vien/nghi-phep", label: "Nghỉ phép", icon: Plane },
      { to: "/nhan-vien/tu-xa", label: "Từ xa & công tác", icon: Briefcase },
    ],
  },
];

function FullScreenLoader() {
  return (
    <div className="flex min-h-svh flex-col items-center justify-center gap-5" aria-busy="true">
      <BrandMark className="size-12" playing />
      <ShimmeringText
        text="Đang kiểm tra phiên đăng nhập…"
        className="text-[14px]"
        color="var(--color-muted-foreground)"
        shimmeringColor="var(--color-foreground)"
      />
    </div>
  );
}

/** Chỉ cần đăng nhập (dùng cho trang tự đổi mật khẩu, mọi vai trò đều vào được). */
function RequireLogin({ children }) {
  const { user, isLoading } = useAuth();
  const location = useLocation();
  if (isLoading) return <FullScreenLoader />;
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  return children;
}

/** Chặn truy cập theo quyền nghiệp vụ từ API phiên đăng nhập. */
function RequireRole({ role, children }) {
  const { user, isLoading, error, retry } = useAuth();
  const location = useLocation();

  if (isLoading) return <FullScreenLoader />;
  if (error) {
    return (
      <div className="mx-auto flex min-h-svh max-w-md items-center px-4">
        <ErrorState error={error} onRetry={retry} className="w-full" />
      </div>
    );
  }
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  if (!hasRole(user, role)) return <Navigate to={homeFor(user)} replace />;
  return children;
}

function RootRedirect() {
  const { user, isLoading } = useAuth();
  if (isLoading) return <FullScreenLoader />;
  return <Navigate to={user ? homeFor(user) : "/login"} replace />;
}

function GuestOnly({ children }) {
  const { isLoading } = useAuth();
  return isLoading ? <FullScreenLoader /> : children;
}

export function AppRoutes() {
  const { user, isLoading } = useAuth();
  // Tài khoản dùng mật khẩu tạm phải đổi mật khẩu trước khi vào bất kỳ khu vực nào.
  if (!isLoading && user?.must_change_password) return <ChangePasswordPage />;
  return (
    <Routes>
      <Route path="/" element={<RootRedirect />} />
      <Route path="/login" element={<GuestOnly><LoginPage /></GuestOnly>} />
      <Route path="/doi-mat-khau" element={<RequireLogin><ChangePasswordPage voluntary /></RequireLogin>} />

      <Route path="/nhan-su" element={<RequireRole role="HR"><AdminShell groups={HR_NAV} title="Nhân sự" subtitle="Quản lý nhân sự" searchLabel="Tìm trang, nhân viên…" /></RequireRole>}>
        <Route index element={<HrOverviewPage />} />
        <Route path="ho-so-hop-dong" element={<ContractDocumentsPage />} />
        <Route path="nhan-vien" element={<EmployeesPage />} />
        <Route path="phong-ban" element={<DepartmentsPage />} />
        <Route path="nghi-phep" element={<LeaveRequestsPage />} />
        <Route path="lam-them" element={<OvertimeReviewPage />} />
        <Route path="tu-xa" element={<RemoteReviewPage />} />
        <Route path="mang-van-phong" element={<OfficeNetworksPage />} />
        <Route path="phan-hoi-poly" element={<ChatFeedbackPage />} />
        <Route path="hop-dong" element={<ContractsPage />} />
      </Route>

      <Route path="/ke-toan" element={<RequireRole role="ACCOUNTANT"><AdminShell groups={ACCOUNTANT_NAV} title="Kế toán" subtitle="Quản lý tiền lương" searchLabel="Tìm trang…" /></RequireRole>}>
        <Route index element={<AccountantOverviewPage />} />
        <Route path="cham-cong" element={<AttendancePage />} />
        <Route path="bang-luong" element={<PayrollPage />} />
      </Route>

      <Route path="/nhan-vien" element={<RequireRole role="EMPLOYEE"><AdminShell groups={EMPLOYEE_NAV} title="Cổng nhân viên" subtitle="Cổng nhân viên" searchLabel="Tìm trang…" /></RequireRole>}>
        <Route index element={<EmployeeOverview />} />
        <Route path="ho-so" element={<EmployeeProfile />} />
        <Route path="phieu-luong" element={<EmployeePayslips />} />
        <Route path="cham-cong" element={<EmployeeAttendance />} />
        <Route path="nghi-phep" element={<EmployeeLeave />} />
        <Route path="lam-them" element={<EmployeeOvertimePage />} />
        <Route path="tu-xa" element={<RemoteWorkPage />} />
        <Route path="cham-cong-khuon-mat" element={<FaceAttendancePage />} />
        <Route path="dong-nghiep" element={<EmployeeTeam />} />
        <Route path="thong-bao" element={<EmployeeNotifications />} />
      </Route>

      <Route path="*" element={<RootRedirect />} />
    </Routes>
  );
}

export function createQueryClient() {
  return new QueryClient({
    defaultOptions: {
      queries: { refetchOnWindowFocus: false, retry: (count, err) => err?.status !== 401 && err?.status !== 403 && count < 1 },
    },
  });
}

const queryClient = createQueryClient();

export default function App() {
  return (
    <ThemeProvider>
      <MotionConfig reducedMotion="user">
        <QueryClientProvider client={queryClient}>
          <AuthProvider>
            {/* useTransitions: điều hướng chạy trong startTransition → hiệu ứng chuyển trang (View Transitions) */}
            <BrowserRouter useTransitions>
              <AppRoutes />
              <PolyAssistant />
            </BrowserRouter>
            <Toaster />
          </AuthProvider>
        </QueryClientProvider>
      </MotionConfig>
    </ThemeProvider>
  );
}
