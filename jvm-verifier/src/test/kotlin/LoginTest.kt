import com.carrierpony.core.*
import org.json.JSONObject
import org.junit.Assert.*
import org.junit.Test

class LoginTest {
    @Test fun login() {
        for (scheme in listOf(Signing.LEGACY, Signing.ED, Signing.DSA65, Signing.DSA87)) {
            val identity = IdentityOptions(scheme).generate("Test")
            val nonce = "17".repeat(32)
            val payload = JSONObject().put("pubkey",identity.armoredPublicKey).put("fpr",identity.fingerprint)
                .put("data",nonce).put("sig",CPMessenger.detachedSignature(nonce.toByteArray(),identity.secretKey))
            assertTrue(scheme.title, verify(payload))
            assertFalse(verify(payload.put("data","18".repeat(32))))
            assertFalse(verify(payload.put("data",nonce).put("fpr","F".repeat(identity.fingerprint.length))))
        }
    }
}
