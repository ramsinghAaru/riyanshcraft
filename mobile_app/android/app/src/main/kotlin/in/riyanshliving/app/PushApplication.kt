package `in`.riyanshliving.app

import android.app.Application
import com.google.firebase.FirebaseApp
import com.google.firebase.FirebaseOptions

class PushApplication : Application() {
    override fun onCreate() {
        super.onCreate()
        if (FirebaseApp.getApps(this).isNotEmpty()) return

        val preferences = getSharedPreferences(preferencesName, MODE_PRIVATE)
        val values = optionKeys.associateWith { preferences.getString(it, null).orEmpty() }
        if (values.values.any { it.isEmpty() }) return

        // Initialise before Android delivers a background message to a stopped Dart process.
        val options = FirebaseOptions.Builder()
            .setApplicationId(values.getValue("appId"))
            .setApiKey(values.getValue("apiKey"))
            .setGcmSenderId(values.getValue("messagingSenderId"))
            .setProjectId(values.getValue("projectId"))
            .build()
        FirebaseApp.initializeApp(this, options)
    }

    companion object {
        const val preferencesName = "firebase_push_options"
        val optionKeys = listOf("appId", "apiKey", "messagingSenderId", "projectId")
    }
}
