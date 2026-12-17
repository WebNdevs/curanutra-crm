<?php

namespace App\Services;

class AiSafetyGuardService
{
    /**
     * Detect OTP, PIN, password, UPI, card, or bank-detail solicitation/disclosure in AI text.
     * Allows benign shipping pincode requests (e.g. "pincode" / "pin code").
     */
    public static function detectSensitiveFinancialOrOtp(string $text): ?string
    {
        $normalized = strtolower(trim($text));
        if ($normalized === '') {
            return null;
        }

        // Remove shipping pincode phrases before checking for PIN/OTP keywords.
        $withoutPincode = preg_replace('/\bpin[\s-]*codes?\b/i', '', $normalized) ?? $normalized;

        $otpPattern = '/\b(?:otp|one[\s-]*time[\s-]*password|verification[\s-]*code|auth(?:entication)?[\s-]*code|security[\s-]*code|m[\s-]*pin|t[\s-]*pin|upi[\s-]*pin|atm[\s-]*pin|cvv|cvc)\b|\b(?:upi|atm|bank|card|login|security)\s+pin\b|\bpin\s+(?:number|share|batao|bhejo|do|send|enter|verify|bataiye|dijiye)\b/i';
        if (preg_match($otpPattern, $withoutPincode) === 1) {
            return 'otp_or_pin_prohibited';
        }

        $bankPattern = '/\b(?:bank[\s-]*account|account[\s-]*number|a\/c[\s-]*(?:no|num|number)|ifsc|swift[\s-]*code|iban|routing[\s-]*number|bank[\s-]*details|debit[\s-]*card|credit[\s-]*card|card[\s-]*number|card[\s-]*details|net[\s-]*banking|passbook|upi[\s-]*id|vpa)\b|[a-z0-9._-]{2,}@(?:okicici|okhdfcbank|oksbi|okaxis|ybl|ibl|axl|paytm|upi|apl|icici|sbi)\b/i';
        if (preg_match($bankPattern, $withoutPincode) === 1) {
            return 'bank_or_payment_details_prohibited';
        }

        return null;
    }
}
