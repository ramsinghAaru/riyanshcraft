package `in`.riyanshliving.app

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "in.riyanshliving.app/firebase_push")
            .setMethodCallHandler { call, result ->
                if (call.method != "savePublicOptions") {
                    result.notImplemented()
                    return@setMethodCallHandler
                }
                val options = call.arguments as? Map<*, *>
                if (options == null || PushApplication.optionKeys.any { options[it] !is String }) {
                    result.error("invalid_options", "Firebase options are incomplete.", null)
                    return@setMethodCallHandler
                }
                val editor = getSharedPreferences(PushApplication.preferencesName, MODE_PRIVATE).edit()
                for (key in PushApplication.optionKeys) {
                    editor.putString(key, options[key] as String)
                }
                editor.apply()
                result.success(null)
            }
    }
}
