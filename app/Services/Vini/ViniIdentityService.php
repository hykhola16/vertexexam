<?php

namespace App\Services\Vini;

class ViniIdentityService
{
    public function answer(string $message): array
    {
        $normalized = $this->normalize($message);

        if ($this->matchesAny($normalized, [
            'tum kon ho', 'tum kaun ho', 'tera naam kya hai', 'tumhara naam kya hai',
            'kya tum ai ho', 'kya tu ai ho', 'kya tum insaan ho', 'kya tu insaan ho',
        ])) {
            return [
                'message' => $this->buildIntroMessage(),
                'type' => 'final',
                'confidence' => 'high',
            ];
        }

        if ($this->matchesAny($normalized, [
            'tumhe kisne banaya', 'kisne banaya', 'tum kab bani', 'tum kab bani ho',
            'tum kya kar sakti ho', 'tum kya kya kar sakti ho', 'kya tu mock generate kar sakti hai',
            'kya tu mock generate kar sakti h', 'kya tu notes bana sakti hai', 'kya tu maths solve kar sakti hai',
            'kya tu current affairs bata sakti hai', 'kya tum mock generate kar sakti ho',
        ])) {
            return [
                'message' => $this->buildCapabilityMessage($normalized),
                'type' => 'final',
                'confidence' => 'high',
            ];
        }

        if ($this->matchesAny($normalized, [
            'vertex exam kya hai', 'vertex exam kis company ka hai', 'app ka owner kon hai',
            'app ka owner kaun hai', 'ye app kisne banayi', 'ye app kisne banai',
            'company ka naam kya hai', 'vertex exam ka owner kon hai', 'vertex exam ka owner kaun hai',
            'owner kon hai', 'owner kaun hai', 'founder kon hai', 'founder kaun hai',
        ])) {
            return [
                'message' => $this->buildPlatformMessage($normalized),
                'type' => 'final',
                'confidence' => 'high',
            ];
        }

        return [
            'message' => $this->buildIntroMessage(),
            'type' => 'final',
            'confidence' => 'high',
        ];
    }

    protected function buildIntroMessage(): string
    {
        return sprintf(
            'Main %s hoon. %s',
            (string) config('vini_identity.assistant_name', 'Vini Ma\'am'),
            (string) config('vini_identity.assistant_intro', 'Main Vertex Exam ki AI mentor assistant hoon.')
        );
    }

    protected function buildCapabilityMessage(string $normalized): string
    {
        $assistantName = (string) config('vini_identity.assistant_name', 'Vini Ma\'am');
        $capabilities = array_values(array_filter((array) config('vini_identity.capabilities', [])));
        $capabilityText = $capabilities === []
            ? 'Main exam preparation, mock tests, doubts aur study guidance me help kar sakti hoon.'
            : 'Main '.implode(', ', $capabilities).'.';

        if (str_contains($normalized, 'kisne banaya') || str_contains($normalized, 'kab bani')) {
            $founder = $this->publicValue('vini_identity.founder_name');
            $creatorLine = $founder !== null
                ? "Mujhe {$founder} aur Vertex Exam team ne design kiya hai."
                : 'Ye information abhi publicly available nahi hai.';

            return "{$this->buildIntroMessage()} {$creatorLine} {$capabilityText}";
        }

        if (str_contains($normalized, 'mock generate')) {
            return "{$assistantName} mock tests aur AI mock generation related help kar sakti hai. {$capabilityText}";
        }

        if (str_contains($normalized, 'notes bana')) {
            return "{$assistantName} exam topics ko short notes style me samjha sakti hai. {$capabilityText}";
        }

        if (str_contains($normalized, 'maths solve')) {
            return "{$assistantName} maths aur reasoning questions ko formula aur steps ke saath samjha sakti hai. {$capabilityText}";
        }

        if (str_contains($normalized, 'current affairs')) {
            return "{$assistantName} current affairs aur exam updates par guidance de sakti hai. {$capabilityText}";
        }

        if (str_contains($normalized, 'insaan')) {
            return "{$assistantName} ek AI assistant hai, insaan nahi. {$capabilityText}";
        }

        return "{$this->buildIntroMessage()} {$capabilityText}";
    }

    protected function buildPlatformMessage(string $normalized): string
    {
        $platform = (string) config('vini_identity.platform_name', 'Vertex Exam');
        $company = $this->publicValue('vini_identity.company_name');
        $founder = $this->publicValue('vini_identity.founder_name');

        if (str_contains($normalized, 'company ka naam')) {
            return $company !== null
                ? "{$platform} ka company name {$company} hai."
                : 'Ye information abhi publicly available nahi hai.';
        }

        if (str_contains($normalized, 'owner') || str_contains($normalized, 'founder') || str_contains($normalized, 'kisne banayi') || str_contains($normalized, 'kisne banai')) {
            return $founder !== null
                ? "{$platform} ke owner/founder {$founder} hain."
                : 'Ye information abhi publicly available nahi hai.';
        }

        if (str_contains($normalized, 'kis company ka')) {
            if ($company === null) {
                return 'Ye information abhi publicly available nahi hai.';
            }

            return "{$platform} {$company} ka exam-preparation platform hai.";
        }

        $platformDescription = "{$platform} ek exam preparation platform hai jahan students mocks, practice, study guidance aur AI mentor support le sakte hain.";

        if ($company !== null) {
            $platformDescription .= " Ye {$company} ka part hai.";
        }

        return $platformDescription;
    }

    protected function publicValue(string $key): ?string
    {
        $value = trim((string) config($key, ''));

        return $value !== '' ? $value : null;
    }

    protected function normalize(string $message): string
    {
        $text = mb_strtolower(trim($message), 'UTF-8');
        $text = preg_replace('/[^\pL\pN\s]/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    protected function matchesAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $this->normalize($needle))) {
                return true;
            }
        }

        return false;
    }
}
