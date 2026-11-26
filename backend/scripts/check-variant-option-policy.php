<?php
require __DIR__.'/../app/Services/VariantModifierPolicy.php';
require __DIR__.'/../app/Services/VariantOptionPolicy.php';
use App\Services\VariantOptionPolicy as P;
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$n++;}
function reject(callable $f,string $name):void{try{$f();}catch(InvalidArgumentException){check(true,$name);return;}throw new RuntimeException($name);}
$groups=[['id'=>2,'min'=>1,'max'=>2,'options'=>[5,3]],['id'=>1,'min'=>0,'max'=>1,'options'=>[1,2]]];
check(P::resolve($groups,null)===[1=>[1,2],2=>[3,5]],'inherit active options');
check(P::resolve($groups,[5,2])===[1=>[2],2=>[5]],'explicit option subset');
check(P::resolve($groups,[3])===[1=>[],2=>[3]],'optional group empty');
reject(fn()=>P::resolve($groups,[]),'required group impossible');
reject(fn()=>P::resolve($groups,[3,99]),'detached option');
reject(fn()=>P::resolve($groups,[3,3]),'duplicate option');
reject(fn()=>P::resolve($groups,['3']),'noncanonical ID');
check(P::revision([1],null)===App\Services\VariantModifierPolicy::revision([1]),'legacy revision compatible');
check(P::revision([1],null)!==P::revision([1],[]),'explicit empty revision');
for($i=1;$i<=1000;$i++){ $r=P::resolve([['id'=>1,'min'=>1,'max'=>1,'options'=>[$i,$i+1]]],[$i+1]);if($r!==[1=>[$i+1]])throw new RuntimeException('subset');}
check(true,'1000 subset checks');echo "$n checks passed\n";
