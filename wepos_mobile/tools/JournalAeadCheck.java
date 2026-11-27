package com.wepos.wepos_mobile;
import java.util.Arrays;
import java.nio.charset.StandardCharsets;
import javax.crypto.spec.SecretKeySpec;
import java.security.GeneralSecurityException;
import java.util.HashSet;
import java.util.Base64;
public class JournalAeadCheck {
    static int n;
    static byte[] b(String s){return s.getBytes(StandardCharsets.UTF_8);}
    static void check(boolean yes,String name){if(!yes)throw new AssertionError(name);System.out.println("PASS "+name);n++;}
    interface Attempt{void run() throws GeneralSecurityException;}
    static void reject(Attempt f,String name)throws Exception{try{f.run();}catch(GeneralSecurityException ex){check(true,name);return;}throw new AssertionError(name);}
    public static void main(String[] args)throws Exception{
        var key=new SecretKeySpec(new byte[32],"AES");var other=new SecretKeySpec(new byte[16],"AES");
        var aad=b("checkout|origin|store|user|key|pending");var p=b("{\"amount\":15000}");
        var enc=JournalAead.seal(key,aad,p);
        check(Arrays.equals(p,JournalAead.open(key,aad,enc)),"roundtrip");
        check(!Arrays.equals(enc,JournalAead.seal(key,aad,p)),"fresh nonce");
        reject(()->JournalAead.open(other,aad,enc),"wrong key");
        reject(()->JournalAead.open(key,b("other account"),enc),"wrong scope");
        reject(()->JournalAead.open(key,b("confirmed"),enc),"wrong state");
        var tamper=enc.clone();tamper[tamper.length-1]^=1;
        reject(()->JournalAead.open(key,aad,tamper),"changed tag");
        var nonce=enc.clone();nonce[0]^=1;
        reject(()->JournalAead.open(key,aad,nonce),"changed nonce");
        reject(()->JournalAead.open(key,aad,new byte[28]),"truncated");
        reject(()->JournalAead.seal(key,aad,new byte[JournalAead.MAX+1]),"oversized payload");
        reject(()->JournalAead.seal(key,new byte[0],p),"empty AAD");
        byte[] large=new byte[JournalAead.MAX];check(Arrays.equals(large,JournalAead.open(key,aad,JournalAead.seal(key,aad,large))),"maximum payload");
        var seen=new HashSet<String>();for(int i=0;i<2000;i++){var data=b("record-"+i);var e=JournalAead.seal(key,aad,data);if(!seen.add(Base64.getEncoder().encodeToString(Arrays.copyOf(e,12)))||!Arrays.equals(data,JournalAead.open(key,aad,e)))throw new AssertionError("roundtrip");}
        check(true,"2000 nonce and roundtrip cases");System.out.println(n+" checks passed");
    }
}
