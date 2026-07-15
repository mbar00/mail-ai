<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
echo "<pre>";

exec("python3 --version 2>&1", $out, $code);
echo "aaa";
var_dump($code);
print_r($out);