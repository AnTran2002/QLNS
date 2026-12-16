<?php

require_once __DIR__ . '/ContractReader.php';
require_once __DIR__ . '/ContractValidator.php';
require_once __DIR__ . '/ContractTemplate.php';
require_once __DIR__ . '/../models/ContractDocumentModel.php';

class ContractIntakeException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly ?array $payload = null)
    {
        parent::__construct($message);
    }
}

/**
 * Nhận file hợp đồng tải lên: kiểm tra định dạng → đọc .docx → kiểm tra pháp lý → lưu file + bản ghi contract_documents.
 * Nhân sự tải hợp đồng lên trực tiếp (Quản trị → Hồ sơ hợp đồng).
 */
class ContractIntake
{
    public const MAX_DOCX_BYTES = 5 * 1024 * 1024;
    public const MAX_SCAN_BYTES = 10 * 1024 * 1024;
    private const DOCX_MIME = ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'];
    private const SCAN_MIME = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public static function storageDir(): string
    {
        $dir = PATH_ASSETS_UPLOADS . 'contracts/';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
            file_put_contents($dir . '.htaccess', "Require all denied\n");
        }
        return $dir;
    }

    /**
     * @return array [document_id, validation, dữ liệu đã chuẩn hoá]
     * @throws ContractIntakeException
     */
    public static function handle(?array $docx, ?array $scan, ?int $uploadedBy): array
    {
        if (!$docx || ($docx['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new ContractIntakeException('Chưa chọn file hợp đồng (.docx)');
        }
        self::assertUploaded($docx, self::MAX_DOCX_BYTES, 'File hợp đồng');
        if (!preg_match('/\.docx$/i', $docx['name'])) {
            throw new ContractIntakeException('Hợp đồng mềm phải là file .docx (dùng mẫu tải về từ hệ thống)');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($docx['tmp_name']);
        if (!in_array($mime, self::DOCX_MIME, true)) {
            throw new ContractIntakeException('File hợp đồng không đúng định dạng .docx');
        }

        $scanExt = null;
        if ($scan && ($scan['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $scanExt = self::scanExtension($scan);
        } else {
            $scan = null;
        }

        try {
            $raw = ContractReader::readDocx($docx['tmp_name']);
        } catch (ContractReadException $e) {
            throw new ContractIntakeException($e->getMessage());
        }

        $result = (new ContractValidator())->validate($raw);
        $validation = self::summary($result);
        if (!$result['ok']) {
            throw new ContractIntakeException(
                'Hợp đồng bị từ chối: ' . count($result['errors']) . ' nội dung vi phạm quy định hoặc sai thông tin',
                422,
                ['validation' => $validation, 'extracted' => $result['data']]
            );
        }

        $hash = hash_file('sha256', $docx['tmp_name']);
        $model = new ContractDocumentModel();
        $dup = $model->findActiveByHash($hash);
        if ($dup) {
            throw new ContractIntakeException('File hợp đồng này đã được tải lên trước đó (hồ sơ #' . $dup['id'] . ')', 409);
        }

        $dir = self::storageDir();
        $stored = bin2hex(random_bytes(16)) . '.docx';
        if (!move_uploaded_file($docx['tmp_name'], $dir . $stored)) {
            throw new ContractIntakeException('Không lưu được file hợp đồng', 500);
        }
        $scanName = $scanPath = null;
        if ($scan) {
            $scanPath = bin2hex(random_bytes(16)) . '.' . $scanExt;
            if (!move_uploaded_file($scan['tmp_name'], $dir . $scanPath)) {
                @unlink($dir . $stored);
                throw new ContractIntakeException('Không lưu được bản scan', 500);
            }
            $scanName = self::safeName($scan['name']);
        }

        $id = $model->create([
            'contract_number' => $result['data']['contract_number'],
            'source' => 'HR',
            'original_filename' => self::safeName($docx['name']),
            'stored_path' => $stored,
            'file_hash' => $hash,
            'scan_filename' => $scanName,
            'scan_path' => $scanPath,
            'extracted_data' => json_encode(['raw' => $raw, 'data' => $result['data']], JSON_UNESCAPED_UNICODE),
            'validation' => json_encode($validation, JSON_UNESCAPED_UNICODE),
            'uploaded_by' => $uploadedBy,
        ]);
        return [$id, $validation, $result['data']];
    }

    /**
     * Tạo hồ sơ nháp từ thông tin ứng viên (OCR CCCD + nhân sự nhập thêm): sinh file .docx đã điền sẵn để in và ký.
     * Cho phép còn thiếu trường (nhân sự bổ sung sau); chỉ chặn khi có nội dung vi phạm pháp luật.
     * @return array [document_id, validation, dữ liệu đã chuẩn hoá]
     * @throws ContractIntakeException
     */
    public static function createDraft(array $raw, int $uploadedBy, ?int $userId = null): array
    {
        $result = (new ContractValidator())->validate($raw, $userId);
        $validation = self::summary($result);
        if (!$result['ok']) {
            throw new ContractIntakeException(
                'Thông tin có ' . count($result['errors']) . ' nội dung vi phạm quy định, không thể tạo hợp đồng',
                422,
                ['validation' => $validation, 'extracted' => $result['data']]
            );
        }
        $bytes = ContractTemplate::build(self::prefillFromRaw($raw));
        $stored = bin2hex(random_bytes(16)) . '.docx';
        if (file_put_contents(self::storageDir() . $stored, $bytes) === false) {
            throw new ContractIntakeException('Không lưu được file hợp đồng', 500);
        }
        $name = 'HDLD-' . self::slug($result['data']['full_name'] ?? 'ung-vien') . '.docx';
        $id = (new ContractDocumentModel())->create([
            'contract_number' => $result['data']['contract_number'],
            'source' => 'GENERATED',
            'original_filename' => $name,
            'stored_path' => $stored,
            'file_hash' => hash('sha256', $bytes),
            'scan_filename' => null,
            'scan_path' => null,
            'extracted_data' => json_encode(['raw' => $raw, 'data' => $result['data']], JSON_UNESCAPED_UNICODE),
            'validation' => json_encode($validation, JSON_UNESCAPED_UNICODE),
            'uploaded_by' => $uploadedBy,
            'user_id' => $userId,
        ]);
        return [$id, $validation, $result['data']];
    }

    /**
     * Sửa hồ sơ nháp GENERATED trước khi có bản scan: sinh lại file .docx và thay file cũ.
     * @throws ContractIntakeException
     */
    public static function updateDraft(int $id, array $raw): array
    {
        $model = new ContractDocumentModel();
        $doc = $model->find($id, true);
        if (!$doc) {
            throw new ContractIntakeException('Không tìm thấy hồ sơ hợp đồng', 404);
        }
        if ($doc['source'] !== 'GENERATED') {
            throw new ContractIntakeException('Chỉ sửa được hồ sơ tạo từ thông tin ứng viên', 409);
        }
        if ($doc['status'] !== 'PENDING_REVIEW') {
            throw new ContractIntakeException('Hồ sơ đã được xử lý', 409);
        }
        if ($doc['scan_path']) {
            throw new ContractIntakeException('Hồ sơ đã có bản scan đã ký — không sửa nội dung nữa', 409);
        }
        $result = (new ContractValidator())->validate($raw, $doc['user_id'] !== null ? (int) $doc['user_id'] : null);
        $validation = self::summary($result);
        if (!$result['ok']) {
            throw new ContractIntakeException(
                'Thông tin có ' . count($result['errors']) . ' nội dung vi phạm quy định, không thể lưu',
                422,
                ['validation' => $validation, 'extracted' => $result['data']]
            );
        }
        $bytes = ContractTemplate::build(self::prefillFromRaw($raw));
        $stored = bin2hex(random_bytes(16)) . '.docx';
        if (file_put_contents(self::storageDir() . $stored, $bytes) === false) {
            throw new ContractIntakeException('Không lưu được file hợp đồng', 500);
        }
        $model->updateDraft($id, [
            'contract_number' => $result['data']['contract_number'],
            'original_filename' => 'HDLD-' . self::slug($result['data']['full_name'] ?? 'ung-vien') . '.docx',
            'stored_path' => $stored,
            'file_hash' => hash('sha256', $bytes),
            'extracted_data' => json_encode(['raw' => $raw, 'data' => $result['data']], JSON_UNESCAPED_UNICODE),
            'validation' => json_encode($validation, JSON_UNESCAPED_UNICODE),
        ]);
        @unlink(self::storageDir() . basename($doc['stored_path']));
        return [$id, $validation, $result['data']];
    }

    /** Chỉ giữ các trường là chuỗi từ form/OCR để điền vào mẫu; giá trị lạ bị bỏ. */
    private static function prefillFromRaw(array $raw): array
    {
        $out = [];
        foreach (ContractSchema::fields() as $key => $_def) {
            if (isset($raw[$key]) && is_scalar($raw[$key])) {
                $out[$key] = trim((string) $raw[$key]);
            }
        }
        return $out;
    }

    private static function slug(string $s): string
    {
        $ascii = preg_replace('/[^A-Za-z0-9]+/', '-', ContractSchema::stripDiacritics($s));
        return trim((string) $ascii, '-') ?: 'ung-vien';
    }

    /** Lưu bản scan bổ sung cho hồ sơ đã có. Trả về [tên gốc, đường dẫn lưu]. */
    public static function storeScan(array $scan): array
    {
        $ext = self::scanExtension($scan);
        $path = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($scan['tmp_name'], self::storageDir() . $path)) {
            throw new ContractIntakeException('Không lưu được bản scan', 500);
        }
        return [self::safeName($scan['name']), $path];
    }

    public static function summary(array $result): array
    {
        return [
            'missing' => $result['missing'],
            'errors' => $result['errors'],
            'warnings' => $result['warnings'],
            'ok' => $result['ok'],
            'complete' => $result['complete'],
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }

    private static function scanExtension(array $scan): string
    {
        self::assertUploaded($scan, self::MAX_SCAN_BYTES, 'Bản scan');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($scan['tmp_name']);
        if (!isset(self::SCAN_MIME[$mime])) {
            throw new ContractIntakeException('Bản scan phải là PDF, JPG hoặc PNG');
        }
        return self::SCAN_MIME[$mime];
    }

    private static function assertUploaded(array $file, int $max, string $label): void
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new ContractIntakeException("{$label} tải lên không thành công");
        }
        if ($file['size'] > $max) {
            throw new ContractIntakeException("{$label} vượt quá " . ($max / 1024 / 1024) . 'MB');
        }
    }

    private static function safeName(string $name): string
    {
        $name = preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', basename($name));
        return mb_substr($name, 0, 200);
    }
}
