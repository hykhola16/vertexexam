<?php

namespace App\Services\Vini;

use Illuminate\Support\Str;

class ViniEntityExtractorService
{
    public function extract(string $query): array
    {
        $normalized = Str::of(mb_strtolower($query, 'UTF-8'))
            ->replaceMatches('/[^\pL\pN\s]/u', ' ')
            ->replaceMatches('/\s+/u', ' ')
            ->trim()
            ->value();

        $normalized = strtr(' '.$normalized.' ', [
            ' pital ' => ' peetal ',
            ' pitl ' => ' peetal ',
            ' nagri ' => ' nagari ',
            ' kb ' => ' kab ',
            ' kon ' => ' kaun ',
            ' currnt ' => ' current ',
            ' ajj ' => ' aaj ',
            ' ladayi ' => ' ladai ',
            ' cm ' => ' chief minister ',
            ' haryana chief minister ' => ' haryana chief minister mukhyamantri ',
        ]);
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);

        $rules = [
            'pital ki nagri' => ['peetal nagari', 'peetal nagari brass city', 'pital OR nagri OR brass OR city'],
            'pitl ki nagri' => ['peetal nagari', 'peetal nagari brass city', 'pital OR nagri OR brass OR city'],
            'peetal ki nagari' => ['peetal nagari brass city'],
            'brass city' => ['peetal nagari brass city'],
            'panipat ladayi' => ['battle of panipat panipat ladai', 'battle of panipat'],
            'panipat ladai' => ['battle of panipat panipat ladai', 'battle of panipat'],
            'gurugram purana naam' => ['gurgaon old name gurugram'],
            'gurugram naam pahle' => ['gurgaon old name'],
            'surajkund mela' => ['surajkund international crafts mela'],
            'haryana district' => ['haryana districts district count'],
            'haryana chief minister' => ['haryana chief minister mukhyamantri'],
            'haryana cm' => ['haryana chief minister mukhyamantri'],
        ];

        $entities = [];
        $rewrites = [];

        foreach ($rules as $needle => $variants) {
            if (! str_contains($normalized, $needle)) {
                continue;
            }

            $entities[] = $needle;
            $rewrites = array_merge($rewrites, $variants);
        }

        foreach (['panipat', 'peetal', 'nagari', 'gurugram', 'gurgaon', 'surajkund', 'haryana', 'mela', 'brass'] as $entity) {
            if (str_contains($normalized, $entity)) {
                $entities[] = $entity;
            }
        }

        if (preg_match('/\b(article|art)\s*21\b/u', $normalized)) {
            $entities[] = 'article 21';
            $rewrites[] = 'constitution article 21';
        }

        if (preg_match('/\b(lcm|hcf)\b/u', $normalized)) {
            $entities[] = 'lcm hcf';
            $rewrites[] = 'lcm hcf formula';
        }

        return [
            'entities' => array_values(array_unique($entities)),
            'normalized_query' => $normalized,
            'rewrites' => array_values(array_unique(array_filter($rewrites))),
        ];
    }
}
