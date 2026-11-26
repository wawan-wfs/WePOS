package com.wepos.wepos_mobile;

import java.security.GeneralSecurityException;
import java.util.Arrays;
import javax.crypto.Cipher;
import javax.crypto.SecretKey;
import javax.crypto.spec.GCMParameterSpec;

/** Version 1 envelope: 12-byte nonce followed by ciphertext and 16-byte tag. */
public final class JournalAead {
    public static final int MAX = 262144;
    private JournalAead() {}
    private static void validate(byte[] aad, byte[] data, int max) throws GeneralSecurityException {
        if (aad == null || aad.length == 0 || aad.length > 8192 || data == null || data.length == 0 || data.length > max)
            throw new GeneralSecurityException("Invalid journal envelope");
    }
    public static byte[] seal(SecretKey key, byte[] aad, byte[] plain) throws GeneralSecurityException {
        validate(aad, plain, MAX);
        Cipher cipher = Cipher.getInstance("AES/GCM/NoPadding");
        cipher.init(Cipher.ENCRYPT_MODE, key);
        byte[] iv = cipher.getIV();
        if (iv == null || iv.length != 12) throw new GeneralSecurityException("Invalid nonce");
        cipher.updateAAD(aad);
        byte[] encrypted = cipher.doFinal(plain);
        byte[] result = Arrays.copyOf(iv, iv.length + encrypted.length);
        System.arraycopy(encrypted, 0, result, iv.length, encrypted.length);
        return result;
    }
    public static byte[] open(SecretKey key, byte[] aad, byte[] envelope) throws GeneralSecurityException {
        validate(aad, envelope, MAX + 28);
        if (envelope.length < 29) throw new GeneralSecurityException("Truncated envelope");
        Cipher cipher = Cipher.getInstance("AES/GCM/NoPadding");
        cipher.init(Cipher.DECRYPT_MODE, key, new GCMParameterSpec(128, envelope, 0, 12));
        cipher.updateAAD(aad);
        return cipher.doFinal(envelope, 12, envelope.length - 12);
    }
}
