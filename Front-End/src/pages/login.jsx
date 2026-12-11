if (!email.trim() || !password.trim()) {
  setError("Vui lòng nhập đầy đủ thông tin!");
  return;
}
setError("");