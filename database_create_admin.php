<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit('Not found');}
require_once __DIR__.'/database.php';
$name=trim((string)getenv('INITIAL_ADMIN_NAME'));$email=strtolower(trim((string)getenv('INITIAL_ADMIN_EMAIL')));$password=(string)getenv('INITIAL_ADMIN_PASSWORD');
if(strlen($name)<2||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12){fwrite(STDERR,"Atur INITIAL_ADMIN_NAME, INITIAL_ADMIN_EMAIL, dan INITIAL_ADMIN_PASSWORD (minimal 12 karakter) di environment shell, lalu jalankan ulang.\n");exit(1);}
try{$pdo=db();$q=$pdo->prepare("INSERT INTO users (id,name,email,password_hash,role,shop_id,active,phone,address) VALUES ((SELECT next_id FROM (SELECT COALESCE(MAX(id),0)+1 AS next_id FROM users) AS ids),?,?,?,'admin',NULL,1,'','')");$q->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);echo 'Akun admin berhasil dibuat.'.PHP_EOL;}
catch(Throwable $e){fwrite(STDERR,'Akun admin gagal dibuat: '.$e->getMessage().PHP_EOL);exit(1);}
