<?php
declare(strict_types=1);
require __DIR__.'/support/e4_test_bootstrap.php';
$data=dirname(__DIR__).'\\tmp\\e4-synthetic-never-created';
$c=['configuration_source'=>'explicit-test-only','host'=>'127.0.0.1','port'=>'54321','database'=>'e4_test_synthetic','username'=>'e4_test_user','credential_reference'=>'test-secret-store-reference','expected_pid'=>'123','observed_pid'=>'123','expected_process_start'=>'synthetic-start','observed_process_start'=>'synthetic-start','expected_executable'=>'synthetic-executable','observed_executable'=>'synthetic-executable','expected_endpoint'=>'127.0.0.1:54321','observed_endpoint'=>'127.0.0.1:54321','expected_datadir'=>$data,'observed_datadir'=>$data,'expected_database'=>'e4_test_synthetic','observed_database'=>'e4_test_synthetic','expected_version'=>'synthetic-version','observed_version'=>'synthetic-version'];
e4_test_bootstrap_validate($c); // Consistency only; values are deliberately fabricated.
$cases=[];
$bad=$c; unset($bad['credential_reference']); $cases[]=$bad;
$bad=$c; unset($bad['observed_pid']); $cases[]=$bad;
foreach (['host'=>'192.0.2.1','database'=>'capstone_fuzzy_eval','username'=>'root','configuration_source'=>'php/config.php','observed_pid'=>'124','observed_datadir'=>'C:\\xampp\\mysql\\data','expected_endpoint'=>'127.0.0.1:3306','port'=>'3306'] as $key=>$value) { $bad=$c; $bad[$key]=$value; $cases[]=$bad; }
$bad=$c; $bad['expected_datadir']=$bad['observed_datadir']='C:\\xampp\\mysql\\data'; $cases[]=$bad;
$bad=$c; $bad['expected_datadir']=$bad['observed_datadir']=dirname(__DIR__).'\\tmp\\..\\outside'; $cases[]=$bad;
$bad=$c; $bad['config_file']='php/config.php'; $cases[]=$bad;
foreach ($cases as $i=>$bad) { try { e4_test_bootstrap_validate($bad); } catch (InvalidArgumentException $e) { continue; } throw new RuntimeException('Refusal case '.$i.' was accepted'); }
echo 'bootstrap refusal cases: '.count($cases)." passed; no database connection\n";
