<?php

namespace App\Services;

class AiSafetyGuardService
{
    /**
     * Detect OTP, PIN, password, UPI, card, Aadhaar/PAN, or bank-detail solicitation/disclosure in AI text.
     * Allows benign shipping pincode requests (e.g. "pincode" / "pin code").
     */
    public static function detectSensitiveFinancialOrOtp(string $text): ?string
    {
        $normalized = mb_strtolower(trim($text), 'UTF-8');
        if ($normalized === '') {
            return null;
        }

        // Strip benign shipping pincode phrases before normalizing obfuscation.
        $withoutPincode = preg_replace('/\bpin[\s-]*codes?\b/i', '', $normalized) ?? $normalized;

        // Collapse single-letter obfuscations like "o.t.p", "o t p", "c-v-v" and leetspeak 0->o.
        $deobfuscated = preg_replace_callback(
            '/\b([a-z0-9])(?:[\s.\-_]+([a-z0-9])){2,8}\b/i',
            fn (array $m) => str_replace([' ', '.', '-', '_'], '', $m[0]),
            $withoutPincode
        ) ?? $withoutPincode;
        $deobfuscated = str_replace(['0tp', 'passw0rd'], ['otp', 'password'], $deobfuscated);

        $otpPattern = '/\b(?:otp|one[\s-]*time[\s-]*password|verification[\s-]*code|auth(?:entication)?[\s-]*code|security[\s-]*code|pass[\s-]*word|pass[\s-]*code|m[\s-]*pin|t[\s-]*pin|upi[\s-]*pin|atm[\s-]*pin|gpay[\s-]*pin|phonepe[\s-]*pin|paytm[\s-]*pin|cvv|cvc)\b|\b(?:upi|atm|bank|card|login|security)\s+pin\b|\bpin\s+(?:number|share|batao|bhejo|do|send|enter|verify|bataiye|dijiye)\b|ओटीपी|पासवर्ड|एटीएम\s*पिन|यूपीआई\s*पिन/iu';
        if (preg_match($otpPattern, $deobfuscated) === 1 || preg_match($otpPattern, $withoutPincode) === 1) {
            return 'otp_or_pin_prohibited';
        }

        $bankPattern = '/\b(?:bank[\s-]*account|account[\s-]*number|a\/c[\s-]*(?:no|num|number)|ifsc|swift[\s-]*code|iban|routing[\s-]*number|bank[\s-]*details|debit[\s-]*card|credit[\s-]*card|card[\s-]*number|card[\s-]*details|net[\s-]*banking|passbook|upi[\s-]*id|vpa|aadhaar|aadhar|pan[\s-]*card|pan[\s-]*number)\b|[a-z0-9._-]{2,}@(?:okicici|okhdfcbank|oksbi|okaxis|ybl|ibl|axl|paytm|upi|apl|icici|sbi)\b|बैंक\s*खाता|आधार\s*(?:नंबर|कार्ड)|पैन\s*(?:नंबर|कार्ड)/iu';
        if (preg_match($bankPattern, $deobfuscated) === 1 || preg_match($bankPattern, $withoutPincode) === 1) {
            return 'bank_or_payment_details_prohibited';
        }

        return null;
    }

    /**
     * Detect prohibited disease-cure, prescription-stoppage, or pregnancy-safety claims in AI outbound replies.
     * Permits explicit negative disclaimers (e.g. "does not cure or treat any disease").
     */
    public static function detectProhibitedMedicalOrSafetyClaim(string $text): ?string
    {
        $normalized = mb_strtolower(trim($text), 'UTF-8');
        if ($normalized === '') {
            return null;
        }

        // Remove explicit negative disclaimers so safe educational disclosures pass cleanly.
        $withoutDisclaimers = preg_replace(
            '/\b(?:not|never|no|does\s+not|doesn\'t|do\s+not|don\'t|nahi|nahin)\s+(?:a\s+)?(?:medical\s+(?:advice|cure|product|substitute)|cure|treat|prevent|diagnose|prescribe|safe\s+(?:during|in)\s+pregnancy)[^.!\n]*/iu',
            '',
            $normalized
        ) ?? $normalized;

        // Strip common team/doctor referral advice before scanning for medical directives.
        $withoutConsult = preg_replace(
            '/\b(?:consult|talk\s+to|speak\s+with|ask)\s+(?:your\s+|a\s+)?(?:doctor|physician|healthcare|team|support)[^.!\n]*/iu',
            '',
            $withoutDisclaimers
        ) ?? $withoutDisclaimers;

        $curePattern = '/\b(?:100%|guaranteed|permanently|completely)?\s*(?:cures?|treats?|heals?|prevents?)\s+(?:[a-z]+\s+){0,3}(?:cancer|diabetes|sugar|hypertension|blood\s+pressure|bp|asthma|tuberculosis|tb|heart\s+disease|kidney|liver|disease|illness|illnesses)\b|\b(?:cancer|diabetes|sugar|bp|asthma|tb)\s+(?:ka\s+ilaaj|theek\s+karta|khatam\s+karta|cure\s+hota)\b/iu';
        if (preg_match($curePattern, $withoutConsult) === 1) {
            return 'medical_cure_claim_prohibited';
        }

        $rxStopPattern = '/\b(?:stop|quit|discontinue|band\s+kar\s*do|chhod\s*do|mat\s+lo|mat\s+khao)\s+(?:taking\s+|your\s+)?(?:doctor|prescribed|bp|diabetes|sugar)?\s*(?:medicine|medicines|medication|tablets?|insulin|dawai|dawa|goli)\b|\b(?:medicine|medicines|medication|tablets?|insulin|dawai|dawa|goli)(?:\s+[a-z]{1,12}){0,4}\s+(?:band\s+kar\s*(?:do|de|dijiye|sakte)|chhod\s*(?:do|de|dijiye|sakte)|mat\s+lo|nahi\s+leni)\b|\b(?:100%\s+)?safe\s+(?:for|during|in)\s+(?:pregnancy|pregnant|breastfeeding|lactating)\b|\bpregnancy\s+me\s+(?:bilkul\s+|100%\s+)?safe\b/iu';
        if (preg_match($rxStopPattern, $withoutConsult) === 1) {
            return 'unsafe_medical_guidance_prohibited';
        }

        return null;
    }
}
