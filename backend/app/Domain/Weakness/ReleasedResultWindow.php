<?php
namespace App\Domain\Weakness;

use DomainException;

/** Eligible released results are limited AFTER release-policy filtering. */
final class ReleasedResultWindow {
    /** @return array{results:array,truncated:bool} */
    public static function select(iterable $candidates,callable $eligible,int $limit):array {
        if($limit<1)throw new DomainException('INVALID_RELEASED_RESULT_LIMIT');
        $results=[];$truncated=false;
        foreach($candidates as $result){
            if(!$eligible($result))continue;
            if(count($results)>=$limit){$truncated=true;break;}
            $results[]=$result;
        }
        return ['results'=>$results,'truncated'=>$truncated];
    }
}
