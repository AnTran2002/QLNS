<?php

/**
 * Câu xã giao (chào, cảm ơn, tạm biệt, hỏi trợ lý là ai). Trả lời bằng mẫu, không gọi dịch vụ AI.
 */
final class SmallTalk
{
    /** Trả về câu trả lời xã giao, hoặc null nếu không phải câu xã giao. */
    public static function reply(string $question, string $name): ?string
    {
        $q = mb_strtolower(trim($question));
        $q = rtrim($q, " !.?…");

        if (preg_match('/^(cảm ơn|cám ơn|thank|thanks|cảm ơn bạn|cảm ơn nhiều|tks)\b/u', $q)) {
            return 'Không có gì ạ. Nếu cần thêm thông tin về chính sách hay dữ liệu của bạn, cứ hỏi tôi nhé.';
        }
        if (preg_match('/^(tạm biệt|bye|chào tạm biệt|hẹn gặp lại|bái bai)\b/u', $q)) {
            return 'Tạm biệt bạn, chúc bạn một ngày làm việc tốt lành!';
        }
        if (preg_match('/^(chào|xin chào|hello|hi|alo|hey)\b/u', $q)) {
            return "Chào {$name}, rất vui được gặp bạn. Bạn cần tôi hỗ trợ điều gì?";
        }
        if (preg_match('/(bạn là ai|bạn tên gì|bạn là gì|poly ai là gì)/u', $q)) {
            return 'Tôi là Poly AI, trợ lý nhỏ của PeopleOS. Tôi có thể giải thích quy định chấm công, làm thêm giờ, nghỉ phép, làm từ xa và lương, và giúp bạn xem nhanh ngày công, nghỉ phép, thu nhập của chính bạn.';
        }
        if (preg_match('/(bạn làm được gì|bạn giúp được gì|giúp gì được|bạn có thể làm gì|làm được gì)/u', $q)) {
            return "Tôi có thể:\n- Giải thích chính sách: chấm công, làm thêm giờ, nghỉ phép, làm từ xa, bảo hiểm và thuế.\n- Xem nhanh của bạn: ngày công, số ngày phép còn lại, thu nhập tháng này, phiếu lương gần nhất, đồng nghiệp cùng phòng.\n- Hướng dẫn tìm chức năng trên hệ thống.";
        }
        return null;
    }
}
