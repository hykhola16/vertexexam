<?php

namespace App\Services\Gsm;

use Illuminate\Support\Facades\Storage;

final class GsmBannerRenderer
{
    public function render(object $contribution, object $location, string $bannerId): string
    {
        $escape=fn($value)=>htmlspecialchars((string)$value,ENT_XML1|ENT_QUOTES,'UTF-8');
        $name=$escape($contribution->supporter_name);
        $village=$escape($location->village??'');
        $place=$escape(implode(' · ',array_filter([$location->village??null,$location->block??null,$location->district??null])));
        $bannerId=$escape($bannerId);
        $nameSize=$this->fittedSize((string)$contribution->supporter_name,44,29,18);
        $nameFit=$this->fitTextAttributes((string)$contribution->supporter_name,18,330);
        $villageSize=$this->fittedSize((string)($location->village??''),66,42,20);

        $officialLogo=$this->dataUri(public_path('assets/approved/vertexexam-official-logo.png'),'image/png');
        $googlePlayBadge=$this->dataUri(public_path('gsm/assets/google-play-badge.png'),'image/png');
        $haryanaMap=$this->dataUri(public_path('gsm/assets/haryana-outline.png'),'image/png');
        $logoSvg=$officialLogo?'<image href="'.$officialLogo.'" x="590" y="13" width="135" height="96" preserveAspectRatio="xMidYMid meet"/>':'';
        $phoneLogoSvg=$officialLogo?'<image href="'.$officialLogo.'" x="1554" y="326" width="84" height="72" preserveAspectRatio="xMidYMid meet"/>':'';
        $playBadgeSvg=$googlePlayBadge?'<image href="'.$googlePlayBadge.'" x="1444" y="166" width="302" height="96" preserveAspectRatio="xMidYMid meet"/>':'';
        $haryanaMapSvg=$haryanaMap?'<image href="'.$haryanaMap.'" x="1456" y="2" width="147" height="145" preserveAspectRatio="xMidYMid meet"/>':'';
        $portrait=$this->portrait($contribution);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1800 900" role="img" aria-labelledby="title description">
  <title id="title">Vertex Exam ग्राम शिक्षा मिशन डिजिटल बैनर — {$name}</title>
  <desc id="description">{$place} के लिए {$name} का ग्राम शिक्षा मिशन डिजिटल बैनर</desc>
  <metadata>Google Play badge: official Google Play marketing asset. Haryana map: Planemad / Milenioscuro / Wikimedia Commons, CC BY-SA 3.0.</metadata>
  <defs>
    <linearGradient id="paper" x2="0" y2="1"><stop stop-color="#fffdf4"/><stop offset=".7" stop-color="#fff7df"/><stop offset="1" stop-color="#f9e9b9"/></linearGradient>
    <linearGradient id="red" x2="0" y2="1"><stop stop-color="#bd0614"/><stop offset=".5" stop-color="#75000a"/><stop offset="1" stop-color="#a6000d"/></linearGradient>
    <linearGradient id="green" x2="0" y2="1"><stop stop-color="#087a35"/><stop offset="1" stop-color="#004c24"/></linearGradient>
    <linearGradient id="blue" x2="0" y2="1"><stop stop-color="#174e9a"/><stop offset="1" stop-color="#052b69"/></linearGradient>
    <linearGradient id="gold" x2="1"><stop stop-color="#8b5000"/><stop offset=".22" stop-color="#ffd75d"/><stop offset=".52" stop-color="#ef9d00"/><stop offset=".78" stop-color="#fff087"/><stop offset="1" stop-color="#945400"/></linearGradient>
    <radialGradient id="sun"><stop stop-color="#fff7bd"/><stop offset="1" stop-color="#ffdd74" stop-opacity="0"/></radialGradient>
    <filter id="shadow" x="-20%" y="-20%" width="140%" height="150%"><feDropShadow dx="0" dy="5" stdDeviation="5" flood-color="#5d2800" flood-opacity=".32"/></filter>
    <clipPath id="portraitClip"><rect x="52" y="142" width="332" height="393" rx="30"/></clipPath>
    <pattern id="grain" width="16" height="16" patternUnits="userSpaceOnUse"><circle cx="2" cy="3" r=".7" fill="#8c5d17" opacity=".09"/></pattern>
  </defs>
  <rect width="1800" height="900" fill="url(#paper)"/>
  <rect width="1800" height="900" fill="url(#grain)"/>
  <circle cx="1700" cy="20" r="280" fill="url(#sun)"/>

  <!-- Decorative tree canopy -->
  <g fill="#3c861e" opacity=".96"><circle cx="15" cy="15" r="83"/><circle cx="98" cy="4" r="62"/><circle cx="180" cy="-5" r="55"/><circle cx="254" cy="-7" r="43"/></g>
  <g fill="#78ac28"><ellipse cx="70" cy="45" rx="24" ry="12" transform="rotate(-25 70 45)"/><ellipse cx="145" cy="38" rx="25" ry="12" transform="rotate(20 145 38)"/><ellipse cx="220" cy="30" rx="25" ry="11" transform="rotate(-15 220 30)"/></g>
  <path d="M0 0 Q58 52 33 146" fill="none" stroke="#75451f" stroke-width="18"/>

  <!-- Header -->
  {$logoSvg}
  <text x="737" y="82" font-family="Georgia,serif" font-size="80" font-weight="900" fill="#08265f">Vertex<tspan fill="#f04b0b">Exam</tspan><tspan baseline-shift="super" font-size="22" fill="#08265f">®</tspan></text>
  <text x="895" y="126" text-anchor="middle" font-family="Arial,sans-serif" font-size="32" font-weight="900" letter-spacing="1.5" fill="#075a2d">GRAM SHIKSHA MISSION · HARYANA</text>
  <g fill="none" stroke="#efa100" stroke-width="4" stroke-linecap="round"><path d="M448 102h118M1220 102h150"/><path d="M435 71l-28-26m37 10-9-38m26 33 12-37m4 44 33-25m-18 42 40-4M1260 70l-26-27m36 12-8-38m26 34 13-37m4 44 33-26m-17 42 40-4"/></g>
  {$haryanaMapSvg}
  <text x="1530" y="137" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="18" font-weight="900" fill="#a30b10">हरियाणा</text>

  <!-- New year ribbon -->
  <g filter="url(#shadow)"><path d="M405 154 Q415 129 445 129 H1350 Q1380 129 1390 154 L1420 183 L1387 215 Q1378 240 1348 240 H447 Q417 240 408 215 L378 183Z" fill="#f2a800"/><path d="M415 154 Q423 139 448 139 H1347 Q1372 139 1380 154 L1406 183 L1378 211 Q1370 229 1346 229 H449 Q425 229 417 211 L390 183Z" fill="url(#red)"/></g>
  <text x="898" y="202" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="52" font-weight="900" fill="#fff9e6" stroke="#591000" stroke-width="1.5">नव वर्ष 2027 की हार्दिक शुभकामनाएँ</text>

  <!-- Supporter portrait -->
  <rect x="35" y="125" width="366" height="435" rx="40" fill="url(#gold)" filter="url(#shadow)"/>
  <rect x="47" y="137" width="342" height="411" rx="32" fill="#fff"/>
  {$portrait}
  <g filter="url(#shadow)"><path d="M22 535 H413 L399 624 Q394 646 368 646 H67 Q41 646 36 624Z" fill="url(#red)" stroke="#f4b600" stroke-width="9"/></g>
  <text x="218" y="608" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="{$nameSize}" font-weight="900" fill="#ffe66d"{$nameFit}>{$name}</text>

  <!-- Main message -->
  <rect x="425" y="257" width="970" height="224" rx="54" fill="#f5bf14" filter="url(#shadow)"/>
  <rect x="435" y="267" width="950" height="204" rx="46" fill="url(#green)"/>
  <g text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="34" font-weight="800" fill="#fff">
    <text x="910" y="313">हमें यह बताते हुए गर्व है कि <tspan fill="#ffe51a">Vertex Groups</tspan> के साथ</text>
    <text x="910" y="356">मिलकर हमने अपने गाँव के युवाओं के लिए</text>
    <text x="910" y="399">प्रतियोगी परीक्षाओं की <tspan fill="#ffec32">निःशुल्क तैयारी</tspan> का</text>
    <text x="910" y="442">मिशन शुरू किया है।</text>
  </g>
  <path d="M670 493 H1240" stroke="#f0ac00" stroke-width="4"/>
  <text x="910" y="535" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="35" font-weight="900" font-style="italic" fill="#98151c">गाँव का हर युवा आगे बढ़े, हर सपना साकार हो</text>
  <g filter="url(#shadow)"><rect x="625" y="551" width="570" height="61" rx="31" fill="url(#blue)" stroke="#f1b500" stroke-width="4"/></g>
  <text x="910" y="592" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="32" font-weight="900" fill="#fff">शिक्षित युवा · सशक्त गाँव</text>

  <!-- Feature cards -->
  <g font-family="Noto Sans Devanagari,Mangal,sans-serif" text-anchor="middle" font-weight="900" fill="#fff" filter="url(#shadow)">
    <rect x="438" y="630" width="174" height="125" rx="22" fill="#07549d"/><text x="525" y="677" font-size="36">✓</text><text x="525" y="719" font-size="27">मॉक टेस्ट</text>
    <rect x="625" y="630" width="174" height="125" rx="22" fill="#a30d1c"/><text x="712" y="677" font-size="35">▤</text><text x="712" y="712" font-size="22">पिछले वर्षों के</text><text x="712" y="739" font-size="22">प्रश्न</text>
    <rect x="812" y="630" width="174" height="125" rx="22" fill="#087b3c"/><text x="899" y="677" font-size="34">◎</text><text x="899" y="712" font-size="21">कमजोर टॉपिक</text><text x="899" y="739" font-size="21">की पहचान</text>
    <rect x="999" y="630" width="174" height="125" rx="22" fill="#6f1fa8"/><text x="1086" y="677" font-size="34">▣</text><text x="1086" y="712" font-size="23">विषयवार</text><text x="1086" y="739" font-size="23">अभ्यास</text>
    <rect x="1186" y="630" width="174" height="125" rx="22" fill="#d44908"/><text x="1273" y="677" font-size="34">↗</text><text x="1273" y="712" font-size="21">परफॉर्मेंस</text><text x="1273" y="739" font-size="21">विश्लेषण</text>
  </g>

  <!-- Factual Play Store panel -->
  <g filter="url(#shadow)"><rect x="1420" y="157" width="350" height="116" rx="38" fill="url(#red)" stroke="#edaa00" stroke-width="5"/></g>
  {$playBadgeSvg}
  <rect x="1452" y="291" width="288" height="357" rx="45" fill="#111"/>
  <rect x="1465" y="307" width="262" height="323" rx="34" fill="#fff"/>
  <circle cx="1596" cy="319" r="6" fill="#111"/>
  {$phoneLogoSvg}
  <text x="1596" y="428" text-anchor="middle" font-family="Arial,sans-serif" font-size="29" font-weight="900" fill="#111">Vertex Exam</text>
  <text x="1596" y="456" text-anchor="middle" font-family="Arial,sans-serif" font-size="19" font-weight="700" fill="#1555ce">Vertex Groups</text>
  <rect x="1490" y="475" width="212" height="49" rx="25" fill="#09a943"/>
  <text x="1596" y="508" text-anchor="middle" font-family="Arial,sans-serif" font-size="24" font-weight="900" fill="#fff">Install</text>
  <g font-family="Noto Sans Devanagari,Mangal,sans-serif" text-anchor="middle" fill="#273047"><text x="1596" y="558" font-size="23" font-weight="900">परीक्षा की तैयारी</text><text x="1596" y="590" font-size="20">अब अपने मोबाइल पर</text><text x="1596" y="617" font-size="18" font-weight="800" fill="#087438">सुरक्षित · सरल · उपयोगी</text></g>
  <rect x="1411" y="670" width="360" height="70" rx="35" fill="url(#blue)" stroke="#f2b500" stroke-width="6"/>
  <text x="1591" y="714" text-anchor="middle" font-family="Arial,sans-serif" font-size="21" font-weight="900" fill="#fff">WhatsApp: +91 8278282745</text>

  <!-- Village landscape and village name -->
  <path d="M0 825 Q155 790 322 828 Q484 852 640 822 Q814 790 1000 830 Q1190 858 1394 822 Q1605 785 1800 830 V900 H0Z" fill="#79b83a"/>
  <path d="M0 853 Q235 820 490 862 Q745 890 1015 850 Q1270 815 1490 860 Q1640 882 1800 858 V900 H0Z" fill="#f1c932"/>
  <g stroke="#b79514" stroke-width="2" opacity=".65"><path d="M0 813l280 87M80 790l300 110M1450 785l-280 115M1560 790l-260 110M1700 800l-190 100"/></g>
  <g transform="translate(1450 724)"><rect x="0" y="18" width="108" height="66" fill="#fff0c9" stroke="#9a5521" stroke-width="3"/><path d="M-8 23L54-12l63 35Z" fill="#d75a16"/><rect x="42" y="48" width="25" height="36" fill="#744220"/><line x1="54" y1="-12" x2="54" y2="-54" stroke="#543517" stroke-width="4"/><path d="M56-53l48 12-48 15Z" fill="#f47b20"/><path d="M56-41l48 6-48 5Z" fill="#fff"/><path d="M56-34l48 7-48 1Z" fill="#138445"/><rect x="25" y="5" width="60" height="26" rx="12" fill="#fff5cf" stroke="#b37416"/><text x="55" y="25" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="21" font-weight="900" fill="#176b28">गाँव</text></g>
  <g filter="url(#shadow)"><path d="M440 774 H1365 L1410 900 H395Z" fill="url(#red)" stroke="#e5a500" stroke-width="8"/></g>
  <text x="902" y="854" text-anchor="middle" font-family="Noto Sans Devanagari,Mangal,sans-serif" font-size="{$villageSize}" font-weight="900" fill="#ffe65b">गाँव: <tspan fill="#fff">{$village}</tspan></text>
  <text x="1768" y="884" text-anchor="end" font-family="Arial,sans-serif" font-size="14" fill="#fff" opacity=".8">{$bannerId}</text>
</svg>
SVG;
    }

    private function portrait(object $contribution): string
    {
        if (!empty($contribution->banner_photo_consent)
            && !empty($contribution->supporter_photo_path)
            && Storage::disk('local')->exists($contribution->supporter_photo_path)) {
            $mime=in_array($contribution->supporter_photo_mime,['image/jpeg','image/png','image/webp'],true)
                ?$contribution->supporter_photo_mime:'image/webp';
            $source='data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($contribution->supporter_photo_path));
            return '<image href="'.$source.'" x="52" y="142" width="332" height="393" preserveAspectRatio="xMidYMid slice" clip-path="url(#portraitClip)"/>';
        }

        return <<<'SVG'
<g clip-path="url(#portraitClip)">
  <rect x="52" y="142" width="332" height="393" fill="#edf0f2"/>
  <circle cx="218" cy="292" r="88" fill="#696969"/>
  <path d="M126 294 Q130 193 218 191 Q306 193 310 294 Q282 239 218 231 Q154 239 126 294Z" fill="#575757"/>
  <path d="M72 548 Q82 388 218 377 Q354 388 364 548Z" fill="#5c5c5c"/>
  <path d="M171 364 Q218 397 265 364 L276 411 Q218 440 160 411Z" fill="#777"/>
</g>
SVG;
    }

    private function dataUri(string $path, string $mime): ?string
    {
        if (!is_file($path)) return null;
        $contents=file_get_contents($path);
        return $contents===false?null:'data:'.$mime.';base64,'.base64_encode($contents);
    }

    private function fittedSize(string $text, int $maximum, int $minimum, int $comfortableLength): int
    {
        $length=function_exists('mb_strlen')?mb_strlen($text,'UTF-8'):strlen($text);
        if ($length<=$comfortableLength) return $maximum;
        return max($minimum,(int)floor($maximum*$comfortableLength/$length));
    }

    private function fitTextAttributes(string $text, int $maximumNaturalLength, int $safeWidth): string
    {
        $length=function_exists('mb_strlen')?mb_strlen(trim($text),'UTF-8'):strlen(trim($text));
        if ($length<=$maximumNaturalLength) return '';
        return ' textLength="'.$safeWidth.'" lengthAdjust="spacingAndGlyphs"';
    }
}
