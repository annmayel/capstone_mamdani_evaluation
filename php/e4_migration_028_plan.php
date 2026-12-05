<?php
declare(strict_types=1);

/** Pure metadata analysis. This function does not connect to or modify a database. */
function e4_migration_028_plan(string $database, string $table, bool $tableExists, array $columns): array
{
    $expected=['individual_examination_record','examination_questions','evidence_references','revision_routing_record','acknowledgement_record'];
    if($database==='' || $table!=='e4_consolidated_verdicts' || !$tableExists)throw new InvalidArgumentException('Exact database and existing E4 table are required.');
    $found=[];
    foreach($columns as $column){
        foreach(['TABLE_SCHEMA','TABLE_NAME','COLUMN_NAME','DATA_TYPE','COLUMN_TYPE','IS_NULLABLE'] as $key)if(!isset($column[$key])||!is_string($column[$key]))throw new InvalidArgumentException('Incomplete column metadata.');
        if($column['TABLE_SCHEMA']!==$database||$column['TABLE_NAME']!==$table)throw new InvalidArgumentException('Metadata belongs to a different database or table.');
        $name=$column['COLUMN_NAME'];if(!in_array($name,$expected,true))continue;
        if(isset($found[$name]))throw new InvalidArgumentException('Duplicate column metadata.');
        if(strtolower($column['DATA_TYPE'])!=='text'||strtolower($column['COLUMN_TYPE'])!=='text'||strtoupper($column['IS_NULLABLE'])!=='YES')throw new InvalidArgumentException('Incompatible column: '.$name);
        $found[$name]=true;
    }
    return array_values(array_filter($expected,static fn(string $name): bool=>!isset($found[$name])));
}
