<?php
declare(strict_types=1);
$root=dirname(__DIR__);
function checkDesign(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo $label." PASS\n";
}
$design=file_get_contents($root.'/viewer/design.css');
foreach (['admin/admin.css','viewer/timetable.css'] as $file) {
    $css=file_get_contents($root.'/'.$file);
    checkDesign(str_starts_with($css,"@import url('/?asset=design.css');"),$file.' shared import');
    checkDesign(!str_contains($css,'@font-face'),$file.' no duplicate fonts');
}
foreach (['--accent:#ff3636','--font-body:','--control-height:40px','--touch-height:44px','--content-wide:','prefers-reduced-motion'] as $token) {
    checkDesign(str_contains($design,$token),'shared '.$token);
}
checkDesign(substr_count($design,'@font-face')===4,'four local font faces');
foreach (['Barlow-Regular.ttf','Barlow-SemiBold.ttf','Barlow-Bold.ttf','BebasNeue-Regular.ttf'] as $font) {
    checkDesign(is_file($root.'/fonts/'.$font),'local '.$font);
}
$code='$_GET=["asset"=>"design.css"]; $secureCookies=false; require '.var_export($root.'/src/web.php',true).';';
$proc=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP');
$out=stream_get_contents($pipes[1]); fclose($pipes[1]);
$err=stream_get_contents($pipes[2]); fclose($pipes[2]);
checkDesign(proc_close($proc)===0 && $err==='' && $out===$design,'shared CSS asset response');
