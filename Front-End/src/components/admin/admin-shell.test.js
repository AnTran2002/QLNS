import { describe, expect, it } from "vitest";
import { isActive } from "@/components/admin/admin-shell";

describe("isActive (điều hướng sidebar)", () => {
  it("không sáng mục cha khi đang ở mục có tiền tố giống hệt", () => {
    expect(isActive({ to: "/nhan-vien/cham-cong" }, "/nhan-vien/cham-cong-khuon-mat")).toBe(false);
  });

  it("sáng đúng mục khi đang ở mục đó", () => {
    expect(isActive({ to: "/nhan-vien/cham-cong-khuon-mat" }, "/nhan-vien/cham-cong-khuon-mat")).toBe(true);
    expect(isActive({ to: "/nhan-vien/cham-cong" }, "/nhan-vien/cham-cong")).toBe(true);
  });

  it("trang con theo đoạn đường dẫn vẫn sáng mục cha", () => {
    expect(isActive({ to: "/nhan-su/nhan-vien" }, "/nhan-su/nhan-vien/12")).toBe(true);
  });

  it("mục end chỉ khớp chính xác", () => {
    expect(isActive({ to: "/nhan-vien", end: true }, "/nhan-vien/ho-so")).toBe(false);
    expect(isActive({ to: "/nhan-vien", end: true }, "/nhan-vien")).toBe(true);
  });
});
