<?php

namespace App\Services\Gsm;

final class GsmCertificateRenderer
{
    public function render(object $contribution, object $location, string $certificateId): string
    {
        $escape=fn($value)=>htmlspecialchars((string)$value,ENT_XML1|ENT_QUOTES,'UTF-8');
        $name=$escape($contribution->supporter_name);
        $village=$escape($location->village??'');
        $place=$escape(implode(' · ',array_filter([$location->village??null,$location->block??null,$location->district??null])));
        $issuedAt=$contribution->paid_at?date('d / m / Y',strtotime($contribution->paid_at)):date('d / m / Y');
        $certificateId=$escape($certificateId);
        $nameSize=$this->fittedSize((string)$contribution->supporter_name,50,32,24);
        $placeSize=$this->fittedSize(strip_tags($place),37,25,40);
        $officialLogo=$this->dataUri(public_path('assets/approved/vertexexam-official-logo.png'),'image/png');
        $map=$this->dataUri(public_path('gsm/assets/haryana-map.webp'),'image/webp');
        $logoSvg=$officialLogo?'<image href="'.$officialLogo.'" x="470" y="27" width="150" height="150" preserveAspectRatio="xMidYMid meet"/>':'';
        $mapSvg=$map?'<image href="'.$map.'" x="1190" y="325" width="285" height="315" opacity=".14" preserveAspectRatio="xMidYMid meet"/>':'';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 1120" role="img" aria-labelledby="title description">
  <title id="title">ग्राम शिक्षा गौरव सम्मान पत्र — {$name}</title>
  <desc id="description">{$village} के शिक्षा सहयोगी {$name} के लिए प्रमाण पत्र, आईडी {$certificateId}</desc>
  <defs>
    <linearGradient id="paper" x2="0" y2="1"><stop stop-color="#fffdf5"/><stop offset=".55" stop-color="#fff9e9"/><stop offset="1" stop-color="#fff4d9"/></linearGradient>
    <linearGradient id="gold" x2="1"><stop stop-color="#8e5200"/><stop offset=".18" stop-color="#ffd866"/><stop offset=".45" stop-color="#b66a00"/><stop offset=".72" stop-color="#ffe887"/><stop offset="1" stop-color="#8b4d00"/></linearGradient>
    <linearGradient id="ribbon" x2="0" y2="1"><stop stop-color="#a20d18"/><stop offset=".52" stop-color="#6f0008"/><stop offset="1" stop-color="#a8151d"/></linearGradient>
    <filter id="shadow" x="-20%" y="-20%" width="140%" height="140%"><feDropShadow dx="0" dy="5" stdDeviation="6" flood-color="#6e3b00" flood-opacity=".28"/></filter>
    <pattern id="dots" width="14" height="14" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r=".8" fill="#9a6b1b" opacity=".12"/></pattern>
  </defs>
  <rect width="1600" height="1120" fill="url(#paper)"/>
  <rect width="1600" height="1120" fill="url(#dots)"/>
  <rect x="13" y="13" width="1574" height="1094" rx="22" fill="none" stroke="url(#gold)" stroke-width="18"/>
  <rect x="34" y="34" width="1532" height="1052" rx="16" fill="none" stroke="#d89c19" stroke-width="3"/>
  <rect x="46" y="46" width="1508" height="1028" rx="13" fill="none" stroke="#9f6200" stroke-width="2"/>
  <g fill="none" stroke="url(#gold)" stroke-width="7">
    <path d="M35 125 Q70 45 150 35 Q80 70 72 145 Q115 70 190 52"/>
    <path d="M1565 125 Q1530 45 1450 35 Q1520 70 1528 145 Q1485 70 1410 52"/>
    <path d="M35 995 Q70 1075 150 1085 Q80 1050 72 975 Q115 1050 190 1068"/>
    <path d="M1565 995 Q1530 1075 1450 1085 Q1520 1050 1528 975 Q1485 1050 1410 1068"/>
  </g>
  <g fill="none" stroke-linecap="round">
    <path d="M75 95 Q260 20 450 90" stroke="#f47b20" stroke-width="13"/>
    <path d="M75 112 Q260 37 450 107" stroke="#fff" stroke-width="13"/>
    <path d="M75 129 Q260 54 450 124" stroke="#168044" stroke-width="13"/>
    <path d="M1525 95 Q1340 20 1150 90" stroke="#f47b20" stroke-width="13"/>
    <path d="M1525 112 Q1340 37 1150 107" stroke="#fff" stroke-width="13"/>
    <path d="M1525 129 Q1340 54 1150 124" stroke="#168044" stroke-width="13"/>
  </g>
  {$logoSvg}
  <text x="645" y="116" text-anchor="start" font-family="Georgia,serif" font-size="76" font-weight="800" fill="#102451">Vertex<tspan fill="#ef6c00">Exam</tspan></text>
  <text x="800" y="186" text-anchor="middle" font-family="Georgia,serif" font-size="42" font-weight="700" fill="#172442">Gram Shiksha Mission · Haryana</text>
  <g filter="url(#shadow)">
    <path d="M185 225 L245 250 L245 220 Q245 195 275 195 H1325 Q1355 195 1355 220 L1355 250 L1415 225 L1380 285 L1415 325 L1355 303 L1355 325 Q1355 350 1325 350 H275 Q245 350 245 325 L245 303 L185 325 L220 285 Z" fill="#d59a21"/>
    <path d="M250 205 H1350 V338 H250 Z" fill="url(#ribbon)" stroke="#ffd66a" stroke-width="5"/>
  </g>
  <text x="800" y="297" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="70" font-weight="900" fill="#ffdc73" stroke="#7b3c00" stroke-width="1.5">❖ ग्राम शिक्षा गौरव सम्मान पत्र ❖</text>
  <g transform="translate(800 395)" fill="none" stroke="#da8a00" stroke-width="7" stroke-linecap="round" stroke-linejoin="round">
    <path d="M-70 20 Q-32-12 0 20 Q32-12 70 20 V75 Q32 45 0 77 Q-32 45-70 75 Z" fill="#fffaf0"/>
    <path d="M0 20 V77 M-70 20 Q-35 30 0 77 M70 20 Q35 30 0 77"/>
    <path d="M-15-8 L0-35 L15-8 M-42 0 L-62-22 M42 0 L62-22" stroke="#f47b20"/>
  </g>
  {$mapSvg}
  <text x="800" y="505" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="44" font-weight="800" fill="#331b1b">यह सम्मान पत्र</text>
  <text x="220" y="580" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="39" font-weight="800" fill="#351f1f">श्री/श्रीमती</text>
  <line x1="425" y1="592" x2="1260" y2="592" stroke="#2b2b2b" stroke-width="3"/>
  <text x="830" y="575" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="{$nameSize}" font-weight="900" fill="#7a1019">{$name}</text>
  <text x="238" y="650" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="39" font-weight="800" fill="#351f1f">ग्राम</text>
  <line x1="350" y1="661" x2="1300" y2="661" stroke="#2b2b2b" stroke-width="3"/>
  <text x="825" y="644" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="{$placeSize}" font-weight="800" fill="#0d5b36">{$place}</text>
  <text x="800" y="727" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="34" font-weight="700" fill="#321f1f">को ग्राम शिक्षा मिशन के अंतर्गत विद्यार्थियों की शिक्षा,</text>
  <text x="800" y="775" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="34" font-weight="700" fill="#321f1f">प्रतियोगी परीक्षाओं की तैयारी तथा शैक्षिक जागरूकता को प्रोत्साहित करने में</text>
  <text x="800" y="823" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="34" font-weight="700" fill="#321f1f">उत्कृष्ट योगदान हेतु सम्मानपूर्वक प्रदान किया जाता है।</text>
  <g filter="url(#shadow)"><rect x="430" y="855" width="740" height="74" rx="37" fill="#fff1b7" stroke="#d89a18" stroke-width="4"/><text x="800" y="906" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="43" font-style="italic" font-weight="900" fill="#146333">शिक्षित गाँव — सशक्त हरियाणा</text></g>
  <rect x="150" y="950" width="1300" height="68" rx="16" fill="#fffaf0" stroke="#d89a18" stroke-width="3"/>
  <line x1="800" y1="960" x2="800" y2="1008" stroke="#d89a18" stroke-width="2"/>
  <text x="490" y="994" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="29" font-weight="800" fill="#392121">प्रमाण पत्र आईडी: {$certificateId}</text>
  <text x="1110" y="994" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="29" font-weight="800" fill="#392121">जारी दिनांक: {$issuedAt}</text>
  <line x1="230" y1="1062" x2="600" y2="1062" stroke="#2c2c2c" stroke-width="3"/>
  <text x="415" y="1095" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="27" font-weight="700" fill="#352222">ग्राम / स्थान</text>
  <line x1="1000" y1="1062" x2="1370" y2="1062" stroke="#2c2c2c" stroke-width="3"/>
  <text x="1185" y="1089" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="25" font-weight="800" fill="#352222">अधिकृत हस्ताक्षर · Vertex Groups</text>
</svg>
SVG;
    }

    private function dataUri(string $path,string $mime): ?string
    {
        return is_file($path)?'data:'.$mime.';base64,'.base64_encode((string)file_get_contents($path)):null;
    }

    private function fittedSize(string $text,int $default,int $minimum,int $softLimit): int
    {
        $length=function_exists('mb_strlen')?mb_strlen($text,'UTF-8'):strlen($text);
        return $length<=$softLimit?$default:max($minimum,$default-(int)ceil(($length-$softLimit)*.7));
    }
}
