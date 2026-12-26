import com.carrierpony.core.*;
import org.json.*;
import java.net.URI;
import java.net.http.*;
import java.nio.charset.StandardCharsets;
import java.time.*;
import java.util.Base64;
import java.util.UUID;

/** Run only against the isolated disposable container in tests/container.sh. */
class Smoke {
    private static final HttpClient http = HttpClient.newHttpClient();
    private static final String device = UUID.randomUUID().toString().replace("-", "");
    private static final CPGeneratedIdentity identity =
        new IdentityOptions(Signing.DSA65, Encryption.PQ, 1, "").generate("CI", "ci@example.invalid");

    private static JSONObject post(String route, JSONObject body, int expected) throws Exception {
        HttpRequest request = HttpRequest.newBuilder(URI.create("http://127.0.0.1:19080/v1/" + route))
            .timeout(Duration.ofSeconds(30)).header("Content-Type","application/json")
            .POST(HttpRequest.BodyPublishers.ofString(body.toString())).build();
        var result = http.send(request,HttpResponse.BodyHandlers.ofString());
        if (result.statusCode() != expected) throw new AssertionError(route + " HTTP " + result.statusCode());
        return new JSONObject(result.body());
    }

    private static JSONObject auth() throws Exception {
        var request = new JSONObject().put("fpr",identity.getFingerprint());
        String nonce = post("challenge",request,200).getString("nonce");
        String sig = CPMessenger.INSTANCE.detachedSignature(
            nonce.getBytes(StandardCharsets.US_ASCII),identity.getSecretKey(),null);
        return request.put("nonce",nonce).put("sig",sig).put("device_id",device);
    }

    public static void main(String[] args) throws Exception {
        var registration = auth().put("pubkey",identity.getArmoredPublicKey());
        post("register-device",registration,403);
        registration.put("invite",System.getenv("TEST_INVITE"));
        post("register-device",registration,200);
        post("register-device",registration,401); // a consumed challenge cannot be replayed

        var publicKey = CPArmor.INSTANCE.dearmor(identity.getArmoredPublicKey());
        byte[] cipher = CPMessenger.INSTANCE.signAndEncrypt(
            "hello".getBytes(StandardCharsets.UTF_8),identity.getSecretKey(),null,publicKey);
        String envelope = Base64.getEncoder().encodeToString(cipher);
        var sent = post("send",auth().put("to_fpr",identity.getFingerprint())
            .put("envelope",envelope).put("expires_at",Instant.now().getEpochSecond()+86400),200);
        long seconds = sent.getLong("expires_at") - Instant.now().getEpochSecond();
        if (seconds < 3500 || seconds > 3600) throw new AssertionError("TTL");
        var received = post("inbox",auth(),200).getJSONArray("messages").getJSONObject(0);
        if (!received.getString("envelope").equals(envelope)) throw new AssertionError("delivery");
        post("ack",auth().put("message_ids",new JSONArray().put(sent.getString("message_id"))),200);

        post("blob/start",auth().put("size",1073741825L),413);
        var upload = post("blob/start",auth().put("size",12),200);
        var index = new JSONObject().put("id",upload.getString("id")).put("index",0);
        String part = Base64.getEncoder().encodeToString(new byte[28]); // 12 bytes and a 16-byte tag
        var chunk = new JSONObject(index.toString()).put("data",part);
        post("blob/put",chunk,403);
        chunk.put("write",upload.getString("write"));
        post("blob/put",chunk,200);
        post("blob/put",chunk,200);
        post("blob/put",chunk.put("data","B" + part.substring(1)),409);
        if (!post("blob/get",index,200).getString("data").equals(part)) throw new AssertionError("blob");
        System.out.println("Relay integration passed");
    }
}
