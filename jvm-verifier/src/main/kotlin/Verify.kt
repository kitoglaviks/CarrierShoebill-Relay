import com.carrierpony.core.*
import com.pgpony.android.crypto.pqc.CompositeDocumentVerifier
import org.json.JSONObject
import java.net.*
import java.io.DataInputStream
import java.util.concurrent.*

private fun block(text: String, name: String): ByteArray {
    val value = text.trim()
    require(value.startsWith("-----BEGIN PGP $name-----") && value.endsWith("-----END PGP $name-----"))
    require(value.indexOf("-----BEGIN", 1) == -1)
    return requireNotNull(CPArmor.dearmor(value))
}

// Login uses a fresh 32-byte nonce consumed atomically by PHP. Bind the actual
// primary key to the claimed identity before checking the challenge signature.
internal fun verify(request: JSONObject): Boolean = try {
    val key = request.getString("pubkey")
    val sig = request.getString("sig")
    val fpr = request.getString("fpr")
    val nonce = request.getString("data")
    require(nonce.matches(Regex("[0-9a-f]{64}")) && key.length <= 100000 && sig.length <= 32000)
    val raw = block(key, "PUBLIC KEY BLOCK")
    val packets = CompositeDocumentVerifier.packetsOf(raw)
    require(packets.size in 2..128 && packets.first().first == 6)
    require(packets.drop(1).all { it.first in listOf(2, 13, 14, 17) })
    require(CompositeDocumentVerifier.packetsOf(block(sig, "SIGNATURE")).single().first == 2)
    require(CPKeyInfo.primaryFingerprint(raw) == fpr)
    val contact = CPContactKey.inspect(raw)
    require(contact is CPContactKey.Result.Usable && contact.fingerprint == fpr)
    CPMessenger.verifyDetached(sig, nonce.toByteArray(Charsets.US_ASCII), key)
} catch (_: Exception) { false }

fun main() {
    val pool = ThreadPoolExecutor(2, 2, 0, TimeUnit.SECONDS, ArrayBlockingQueue(24))
    ServerSocket(9173, 32, InetAddress.getByName("127.0.0.1")).use { listener ->
        while (true) {
            val client = listener.accept()
            try {
                pool.execute {
                    client.use { socket ->
                        try {
                            socket.soTimeout = 3000
                            val stream = DataInputStream(socket.getInputStream())
                            val length = stream.readInt()
                            if (length !in 1..160000) return@use
                            val data = ByteArray(length)
                            stream.readFully(data)
                            val valid = verify(JSONObject(String(data, Charsets.UTF_8)))
                            socket.getOutputStream().write(if (valid) 49 else 48)
                        } catch (_: Exception) { /* closed connections and malformed requests fail closed */ }
                    }
                }
            } catch (_: RejectedExecutionException) { client.close() }
        }
    }
}
