<?php
// PHP built-in server router for the disposable development copy only.
$path = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if ( is_file($_SERVER['DOCUMENT_ROOT'].$path) || is_file(rtrim($_SERVER['DOCUMENT_ROOT'].$path,'/').'/index.php') ) { return false; }
require $_SERVER['DOCUMENT_ROOT'].'/index.php';
