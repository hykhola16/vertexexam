import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("org.jetbrains.kotlin.plugin.compose")
    id("org.jetbrains.kotlin.kapt")
    id("com.google.dagger.hilt.android")
}

// Firebase/FCM config is intentionally local-only. CI can compile without the
// ignored google-services.json; developer/release machines use it when present.
if (file("google-services.json").isFile) {
    apply(plugin = "com.google.gms.google-services")
}
android {
    namespace = "in.vertexexam.app"
    compileSdk = 36
    // Release signing is supplied only through ignored local properties or the
    // VERTEX_* environment variables. Never commit passwords or keystores.
    val localSigning = Properties().apply {
        val file = rootProject.file("signing.local.properties")
        if (file.isFile) file.inputStream().use { load(it) }
    }
    fun signingValue(property: String, environment: String): String? =
        (project.findProperty(property) as? String)?.takeIf { it.isNotBlank() }
            ?: localSigning.getProperty(property)?.takeIf { it.isNotBlank() }
            ?: System.getenv(environment)?.takeIf { it.isNotBlank() }
    val releaseStoreFile = signingValue("vertexStoreFile", "VERTEX_STORE_FILE")
    val releaseStorePassword = signingValue("vertexStorePassword", "VERTEX_STORE_PASSWORD")
    val releaseKeyAlias = signingValue("vertexKeyAlias", "VERTEX_KEY_ALIAS")
    val releaseKeyPassword = signingValue("vertexKeyPassword", "VERTEX_KEY_PASSWORD")
    val productionBaseUrl = "https://vertexexam.in/api/v1/"
    val localDebugBaseUrl = "http://192.168.31.128/vertexexamai/backend/public/api/v1/"
    defaultConfig {
        applicationId = "in.vertexexam.app"
        minSdk = 26
        targetSdk = 36
        versionCode = 44
        versionName = "2.0.22"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
        buildConfigField("String", "API_BASE_URL", "\"$productionBaseUrl\"")
        // OneSignal App IDs are public client identifiers. Keep the REST key server-side.
        buildConfigField("String", "ONESIGNAL_APP_ID", "\"20e8dc15-8c31-4dff-a5ed-3ce55f0c6a49\"")
        // SDUI-02 local preview ONLY. This is not a remote release or a production feature.
        val homePilot = (project.findProperty("vertexSduiHomePilot") as? String) == "true"
        buildConfigField("boolean", "VDAE_HOME_PILOT", homePilot.toString())
        // Explicit release gate: enable ONLY after staging / signed-device QA passes.
        // -PvertexSduiRemoteHome=true enables verified HOME sync in a build.
        val remoteHome = (project.findProperty("vertexSduiRemoteHome") as? String) == "true"
        buildConfigField("boolean", "VDAE_REMOTE_HOME", remoteHome.toString())
        // SDUI-06 is a separate opt-in channel; publishing never changes protected native logic.
        // Enable only after Laravel + actual Android device acceptance testing.
        val remoteScreens = (project.findProperty("vertexSduiScreenShells") as? String) == "true"
        buildConfigField("boolean", "VDAE_SCREEN_PRESENTATIONS", remoteScreens.toString())
    }
    buildTypes {
        debug {
            // Local/LAN override is debug-only; cleartext is enabled only by src/debug/AndroidManifest.xml.
            val debugBaseUrl = (project.findProperty("vertexDebugApiBaseUrl") as? String)
                ?: localDebugBaseUrl
            require((debugBaseUrl.startsWith("https://") || debugBaseUrl.startsWith("http://"))
                && debugBaseUrl.endsWith("/")) { "Debug HTTP(S) API URL ending in / required" }
            buildConfigField("String", "API_BASE_URL", "\"$debugBaseUrl\"")
        }
        release {
            signingConfig = signingConfigs.create("release") {
                storeFile = releaseStoreFile?.let { rootProject.file(it) }
                storePassword = releaseStorePassword
                keyAlias = releaseKeyAlias
                keyPassword = releaseKeyPassword
            }
            val releaseBaseUrl = (project.findProperty("vertexApiBaseUrl") as? String)
                ?: productionBaseUrl
            require(releaseBaseUrl.startsWith("https://") && releaseBaseUrl.endsWith("/")) {
                "Release HTTPS API URL ending in / required"
            }
            buildConfigField("String", "API_BASE_URL", "\"$releaseBaseUrl\"")
            buildConfigField("String", "ONESIGNAL_APP_ID", "\"20e8dc15-8c31-4dff-a5ed-3ce55f0c6a49\"")
            ndk {
                debugSymbolLevel = "FULL"
            }
            isMinifyEnabled = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }
    buildFeatures { compose = true; buildConfig = true }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    packaging { resources.excludes.add("META-INF/DEPENDENCIES") }
}
kotlin { compilerOptions { jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17) } }
kapt { correctErrorTypes = true }
dependencies {
    implementation(project(":core:designsystem"))
    implementation(project(":core:adaptive"))
    implementation(project(":core:sdui"))
    implementation(platform("androidx.compose:compose-bom:2025.08.00"))
    implementation("androidx.activity:activity-compose:1.10.1")
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.foundation:foundation")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.compose.material:material-icons-extended")
    implementation("androidx.compose.ui:ui-tooling-preview")
    debugImplementation("androidx.compose.ui:ui-tooling")
    implementation("androidx.navigation:navigation-compose:2.9.3")
    implementation("androidx.lifecycle:lifecycle-runtime-compose:2.9.2")
    implementation("androidx.lifecycle:lifecycle-viewmodel-compose:2.9.2")
    implementation("androidx.lifecycle:lifecycle-viewmodel-ktx:2.9.2")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.10.2")
    implementation("com.google.dagger:hilt-android:2.57.1")
    kapt("com.google.dagger:hilt-android-compiler:2.57.1")
    implementation("androidx.hilt:hilt-navigation-compose:1.2.0")
    implementation("com.squareup.retrofit2:retrofit:2.11.0")
    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("androidx.room:room-runtime:2.7.2")
    implementation("androidx.room:room-ktx:2.7.2")
    kapt("androidx.room:room-compiler:2.7.2")
    implementation("androidx.work:work-runtime-ktx:2.10.3")
    implementation("com.android.billingclient:billing-ktx:9.1.0")
    implementation("com.google.android.play:app-update-ktx:2.1.0")
    implementation("com.cashfree.pg:api:2.8.1")
    implementation("com.onesignal:OneSignal:5.6.1")
    testImplementation("junit:junit:4.13.2")
    testImplementation("org.json:json:20240303")
    testImplementation("com.squareup.okhttp3:mockwebserver:4.12.0")
    androidTestImplementation("androidx.test.ext:junit:1.3.0")
    androidTestImplementation(platform("androidx.compose:compose-bom:2025.08.00"))
    androidTestImplementation("androidx.compose.ui:ui-test-junit4")
}
