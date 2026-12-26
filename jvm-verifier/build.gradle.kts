plugins {
    kotlin("jvm") version "2.2.10"
    application
}
repositories { mavenCentral() }
dependencies {
    implementation("org.bouncycastle:bcprov-jdk18on:1.85")
    implementation("org.bouncycastle:bcpg-jdk18on:1.85")
    implementation("org.json:json:20240303")
    testImplementation("junit:junit:4.13.2")
}
application { mainClass.set("VerifyKt") }
