<?php
require __DIR__.'/../app/Services/VariantModifierPolicy.php';
use App\Services\VariantModifierPolicy as P;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $fn,string $name):void{try{$fn();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
check(P::resolve([3,1,2],null)===[1,2,3],'inherit');
check(P::resolve([3,1,2],[])===[],'explicit empty');
check(P::resolve([3,1,2],[3,1])===[1,3],'canonical subset');
reject(fn()=>P::resolve([1,2],[3]),'detached group');
reject(fn()=>P::resolve([1,2],[1,1]),'duplicate group');
reject(fn()=>P::resolve([1,2],['1']),'string ID');
reject(fn()=>P::resolve([1,2],[0]),'zero ID');
check(P::revision(null)!==P::revision([]),'inherit vs empty revision');
for($i=1;$i<=1000;$i++){if(P::resolve([$i+1,$i],[$i])!==[$i])throw new RuntimeException('property');}
check(true,'1000 subset cases');echo "$n checks passed\n";
