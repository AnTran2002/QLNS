import { createContext, useContext, useMemo } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { api } from "@/lib/api";

const AuthContext = createContext(null);

/**
 * Phiên đăng nhập dựa trên cookie PHPSESSID của Back-End.
 * Khi tải trang, gọi `?action=me` để khôi phục phiên; 401 nghĩa là chưa đăng nhập.
 */
export function AuthProvider({ children }) {
  const queryClient = useQueryClient();

  const meQuery = useQuery({
    queryKey: ["me"],
    queryFn: async () => {
      try {
        return await api.me();
      } catch (err) {
        if (err.status === 401) return null;
        throw err;
      }
    },
    retry: false,
    staleTime: 60_000,
  });

  const loginMutation = useMutation({
    mutationFn: ({ identifier, password }) => api.login(identifier, password),
    onSuccess: async () => {
      queryClient.removeQueries({ predicate: (q) => q.queryKey[0] !== "me" });
      await queryClient.refetchQueries({ queryKey: ["me"] });
    },
  });

  const logoutMutation = useMutation({
    mutationFn: () => api.logout().catch(() => null),
    onSettled: () => {
      queryClient.clear();
      queryClient.setQueryData(["me"], null);
    },
  });

  const value = useMemo(
    () => ({
      session: meQuery.data ?? null,
      user: meQuery.data?.user ?? null,
      isLoading: meQuery.isPending,
      error: meQuery.error,
      retry: meQuery.refetch,
      login: loginMutation.mutateAsync,
      isLoggingIn: loginMutation.isPending,
      logout: logoutMutation.mutateAsync,
    }),
    [meQuery.data, meQuery.isPending, meQuery.error, meQuery.refetch, loginMutation.mutateAsync, loginMutation.isPending, logoutMutation.mutateAsync],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth phải dùng bên trong <AuthProvider>");
  return ctx;
}

export const workspacesFor = (user) => {
  const roles = new Set(["EMPLOYEE", ...(Array.isArray(user?.roles) ? user.roles : [])]);
  return [
    { key: "EMPLOYEE", label: "Cá nhân", path: "/nhan-vien" },
    ...(roles.has("HR") ? [{ key: "HR", label: "Nhân sự", path: "/nhan-su" }] : []),
    ...(roles.has("ACCOUNTANT") ? [{ key: "ACCOUNTANT", label: "Kế toán", path: "/ke-toan" }] : []),
  ];
};

export const hasRole = (user, role) => workspacesFor(user).some((workspace) => workspace.key === role);

/** Vai trò nghiệp vụ chính là trang đầu; mọi tài khoản vẫn có cổng nhân viên. */
export const homeFor = (user) => {
  const workspaces = workspacesFor(user);
  return workspaces.find((workspace) => workspace.key === "HR")?.path
    ?? workspaces.find((workspace) => workspace.key === "ACCOUNTANT")?.path
    ?? "/nhan-vien";
};
