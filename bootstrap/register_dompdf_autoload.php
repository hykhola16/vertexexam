<?php

use Composer\Autoload\ClassLoader;

if (! function_exists('vertexexam_register_dompdf_autoload')) {
    function vertexexam_register_dompdf_autoload(ClassLoader $loader, string $baseDir): void
    {
        $vendorDir = $baseDir.DIRECTORY_SEPARATOR.'vendor';

        $loader->addPsr4('Barryvdh\\DomPDF\\', $vendorDir.DIRECTORY_SEPARATOR.'barryvdh'.DIRECTORY_SEPARATOR.'laravel-dompdf'.DIRECTORY_SEPARATOR.'src');
        $loader->addPsr4('Dompdf\\', $vendorDir.DIRECTORY_SEPARATOR.'dompdf'.DIRECTORY_SEPARATOR.'dompdf'.DIRECTORY_SEPARATOR.'src');
        $loader->addPsr4('FontLib\\', $vendorDir.DIRECTORY_SEPARATOR.'dompdf'.DIRECTORY_SEPARATOR.'php-font-lib'.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'FontLib');
        $loader->addPsr4('Svg\\', $vendorDir.DIRECTORY_SEPARATOR.'dompdf'.DIRECTORY_SEPARATOR.'php-svg-lib'.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'Svg');
        $loader->addPsr4('Masterminds\\', $vendorDir.DIRECTORY_SEPARATOR.'masterminds'.DIRECTORY_SEPARATOR.'html5'.DIRECTORY_SEPARATOR.'src');
        $loader->addPsr4('Sabberworm\\CSS\\', $vendorDir.DIRECTORY_SEPARATOR.'sabberworm'.DIRECTORY_SEPARATOR.'php-css-parser'.DIRECTORY_SEPARATOR.'src');
        $loader->addClassMap([
            'Dompdf\\Cpdf' => $vendorDir.DIRECTORY_SEPARATOR.'dompdf'.DIRECTORY_SEPARATOR.'dompdf'.DIRECTORY_SEPARATOR.'lib'.DIRECTORY_SEPARATOR.'Cpdf.php',
        ]);
    }
}
