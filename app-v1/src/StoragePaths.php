<?php
declare(strict_types=1);
namespace Vozaky;

use InvalidArgumentException;
use RuntimeException;

final class StoragePaths
{
    private string $root;
    private string $webroot;

    public function __construct(string $root, string $webroot)
    {
        $public = realpath($webroot);
        if ($public === false || !is_dir($public)) throw new InvalidArgumentException('Neplatný webroot.');
        $this->webroot = $public;
        // Require an existing configured root; deployment provisions it explicitly.
        $real = realpath($root);
        if ($real === false || !is_dir($real)) throw new InvalidArgumentException('Úložiště neexistuje.');
        $this->assertPrivate($real);
        $normalize = static fn(string $p): string => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace('\\','/',$p)) : str_replace('\\','/',$p);
        if (str_starts_with($normalize($public),rtrim($normalize($real),'/').'/')) throw new RuntimeException('Úložiště nesmí obsahovat webroot.');
        $this->root = $real;
    }

    private function assertPrivate(string $path): void
    {
        $normalize = static function(string $p): string {
            $p = rtrim(str_replace('\\','/',$p),'/');
            return PHP_OS_FAMILY === 'Windows' ? strtolower($p) : $p;
        };
        $p=$normalize($path); $w=$normalize($this->webroot);
        if ($p === $w || str_starts_with($p,$w.'/')) throw new RuntimeException('Úložiště nesmí být ve webrootu.');
    }

    public function root(): string { return $this->root; }

    /** Resolve only canonical identities; never accept an uploaded filename. */
    public function path(string $date, int $line, int $order, bool $createDirectories=false): string
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/',$date,$m) ||
            !checkdate((int)$m[2],(int)$m[3],(int)$m[1]) || $line<1 || $order<1 || $line>2147483647 || $order>2147483647) {
            throw new InvalidArgumentException('Neplatná identita oběhu.');
        }
        $dir=$this->root;
        foreach (['vozaky',$m[1],$m[2],$date] as $part) {
            $dir .= DIRECTORY_SEPARATOR.$part;
            if (is_link($dir)) throw new RuntimeException('Symbolický odkaz v úložišti.');
            if ($createDirectories && !is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) {
                throw new RuntimeException('Nelze vytvořit adresář úložiště.');
            }
            if (file_exists($dir) && !is_dir($dir)) throw new RuntimeException('Neplatný adresář úložiště.');
            if (is_dir($dir)) {
                $real=realpath($dir);
                if ($real===false || $real!==$dir) throw new RuntimeException('Neplatná cesta úložiště.');
                $this->assertPrivate($real);
            }
        }
        $path=$dir.DIRECTORY_SEPARATOR."$line-$order.json";
        if (is_link($path) || (file_exists($path) && !is_file($path))) throw new RuntimeException('Neplatný soubor úložiště.');
        return $path;
    }
}
