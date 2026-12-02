/**
 * In phiếu lương qua một cửa sổ in riêng.
 * Lý do: in trực tiếp từ trang dễ bị trắng do hoạt ảnh (opacity 0), bố cục cuộn hoặc CSS in của trang.
 * Cửa sổ riêng chứa bản sao nội dung cùng toàn bộ kiểu dáng của ứng dụng, và tắt hoạt ảnh.
 */
export function printPayslip(elementId = "payslip-print") {
  const source = document.getElementById(elementId);
  if (!source) {
    window.print();
    return;
  }
  const win = window.open("", "_blank", "width=900,height=1000");
  if (!win) {
    // Trình duyệt chặn cửa sổ mới: in trực tiếp, nội dung vẫn còn trên trang.
    window.print();
    return;
  }
  const styles = Array.from(document.querySelectorAll('link[rel="stylesheet"], style'))
    .map((node) => node.outerHTML)
    .join("");
  win.document.open();
  win.document.write(`<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8" />
<title>Phiếu lương</title>
${styles}
<style>
  *, *::before, *::after { opacity: 1 !important; transform: none !important; animation: none !important; transition: none !important; visibility: visible !important; }
  body { background: #fff !important; color: #000 !important; margin: 0; padding: 24px; }
  .no-print { display: none !important; }
</style>
</head>
<body>${source.outerHTML}</body>
</html>`);
  win.document.close();
  win.focus();
  // Chờ CSS và font tải xong rồi mới mở hộp thoại in.
  let printed = false;
  const go = () => {
    if (printed) return;
    printed = true;
    win.print();
  };
  win.onload = go;
  setTimeout(go, 600);
}
