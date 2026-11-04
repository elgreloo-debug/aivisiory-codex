<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/SnapshotDdl.php';
use AIVisiory\Operations\SnapshotDdl as D;
$n=0;
foreach(["CREATE TABLE `child` (`id` int, `parent_id` int, FOREIGN KEY (`parent_id`) REFERENCES `parent` (`id`)) ENGINE=InnoDB", "CREATE TABLE `child` (`value` decimal(10,2) DEFAULT '1.25', `note` varchar(80) COMMENT 'literal ; -- /* data', `generated` int GENERATED ALWAYS AS (1+2) STORED) ENGINE=InnoDB"] as $ddl){if(!str_starts_with(D::validate('child',$ddl,['child','parent']),'CREATE TABLE'))throw new RuntimeException('valid export rejected');$n++;}
foreach(["CREATE TABLE `child` (id int) ENGINE=InnoDB; DROP TABLE `parent`", "CREATE TABLE `child` (id int) ENGINE=InnoDB AS SELECT * FROM parent", "CREATE TABLE `child` (id int) ENGINE=FEDERATED CONNECTION='mysql://outside/'", "CREATE TABLE `child` (id int) ENGINE=InnoDB DATA DIRECTORY='/tmp'", "CREATE TABLE `child` (id int) ENGINE=InnoDB /*!50000 DROP TABLE parent */", "CREATE TABLE `child` (id int,FOREIGN KEY(id) REFERENCES `outside`.`parent`(id)) ENGINE=InnoDB", "CREATE TABLE `child` (id int,FOREIGN KEY(id) REFERENCES missing(id)) ENGINE=InnoDB", "CREATE TABLE `outside`.`child` (id int) ENGINE=InnoDB"] as $ddl){try{D::validate('child',$ddl,['child','parent']);throw new LogicException('unsafe DDL accepted');}catch(DomainException $e){$n++;}}
echo "PASS $n snapshot DDL scope checks\n";
