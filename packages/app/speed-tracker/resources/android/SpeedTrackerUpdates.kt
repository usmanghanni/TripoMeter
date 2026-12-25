package com.app.plugins.speedtracker

import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageInstaller
import android.net.ConnectivityManager
import android.net.Uri
import android.os.Build
import android.provider.Settings
import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.bridge.BridgeFunction
import com.nativephp.mobile.ui.nativerender.NativeElementBridge
import org.json.JSONObject
import java.io.File
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest

/**
 * Downloads new versions of the app and hands them to Android's package
 * installer, which only accepts one signed with the same key.
 * Namespace: "SpeedTracker.*"
 */
object SpeedTrackerUpdates {

    const val EVENT = "App\\SpeedTracker\\Events\\UpdateProgress"

    @Volatile
    private var downloading: String? = null

    fun send(state: String, version: String, percent: Int = 0, error: String? = null) {
        val payload = mapOf("state" to state, "version" to version, "percent" to percent, "error" to error)
        NativeElementBridge.sendNativeEvent(EVENT, JSONObject(payload).toString())
    }

    private fun directory(context: Context) = File(context.filesDir, "updates")

    private fun apk(context: Context, version: String) =
        File(directory(context), version.filter { it.isLetterOrDigit() || it == '.' } + ".apk")

    private fun isMetered(context: Context): Boolean =
        context.getSystemService(ConnectivityManager::class.java).isActiveNetworkMetered

    class DownloadUpdate(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val context = activity.applicationContext
            val url = parameters["url"] as? String ?: ""
            val version = parameters["version"] as? String ?: ""
            val sha256 = parameters["sha256"] as? String ?: ""

            if (!url.startsWith("https://") || version.isEmpty()) {
                return mapOf("status" to "unavailable")
            }
            if (apk(context, version).isFile) {
                return mapOf("status" to "ready")
            }
            if (downloading == version) {
                return mapOf("status" to "downloading")
            }
            if (parameters["wifi_only"] as? Boolean == true && isMetered(context)) {
                return mapOf("status" to "metered")
            }

            downloading = version
            Thread { download(context, url, version, sha256) }.start()

            return mapOf("status" to "downloading")
        }
    }

    class InstallUpdate(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val version = parameters["version"] as? String ?: ""
            val file = apk(activity, version)

            if (!file.isFile) {
                return mapOf("status" to "missing")
            }

            if (!activity.packageManager.canRequestPackageInstalls()) {
                activity.startActivity(
                    Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${activity.packageName}")),
                )

                return mapOf("status" to "permission_required")
            }

            val context = activity.applicationContext
            Thread {
                try {
                    install(context, file, version)
                } catch (e: Exception) {
                    send("failed", version, error = e.message ?: "The update could not be installed")
                }
            }.start()

            return mapOf("status" to "installing")
        }
    }

    private fun download(context: Context, url: String, version: String, sha256: String) {
        val target = apk(context, version)
        val partial = File(target.path + ".part")

        try {
            // Older downloads are no longer needed.
            directory(context).deleteRecursively()
            directory(context).mkdirs()

            val connection = URL(url).openConnection() as HttpURLConnection
            connection.connectTimeout = 15_000
            connection.readTimeout = 30_000

            try {
                if (connection.responseCode != HttpURLConnection.HTTP_OK || connection.url.protocol != "https") {
                    throw IOException("The update could not be downloaded (${connection.responseCode})")
                }

                val total = connection.contentLengthLong
                val digest = MessageDigest.getInstance("SHA-256")
                var received = 0L
                var shown = -1

                connection.inputStream.use { input ->
                    partial.outputStream().use { output ->
                        val buffer = ByteArray(64 * 1024)
                        while (true) {
                            val count = input.read(buffer)
                            if (count < 0) {
                                break
                            }
                            output.write(buffer, 0, count)
                            digest.update(buffer, 0, count)
                            received += count

                            val percent = if (total > 0) (received * 100 / total).toInt() else 0
                            if (percent / 5 != shown / 5 || shown < 0) {
                                shown = percent
                                send("downloading", version, percent)
                            }
                        }
                    }
                }

                if (total > 0 && received != total) {
                    throw IOException("The download was cut short")
                }

                val actual = digest.digest().joinToString("") { "%02x".format(it.toInt() and 0xFF) }
                if (sha256.isNotEmpty() && !actual.equals(sha256, ignoreCase = true)) {
                    throw IOException("The download was damaged")
                }
            } finally {
                connection.disconnect()
            }

            if (context.packageManager.getPackageArchiveInfo(partial.path, 0)?.packageName != context.packageName) {
                throw IOException("The download isn't this app")
            }
            if (!partial.renameTo(target)) {
                throw IOException("The update could not be saved")
            }

            downloading = null
            send("ready", version, 100)
        } catch (e: Exception) {
            partial.delete()
            downloading = null
            send("failed", version, error = e.message ?: "The update could not be downloaded")
        }
    }

    private fun install(context: Context, file: File, version: String) {
        val installer = context.packageManager.packageInstaller
        val params = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL)
        params.setAppPackageName(context.packageName)
        params.setSize(file.length())
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            // Honoured only once the app has installed its own update before.
            params.setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED)
        }

        val id = installer.createSession(params)
        installer.openSession(id).use { session ->
            session.openWrite("app.apk", 0, file.length()).use { output ->
                file.inputStream().use { it.copyTo(output) }
                session.fsync(output)
            }

            // The installer fills in the result, so the intent must be mutable.
            val mutable = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) PendingIntent.FLAG_MUTABLE else 0
            val result = PendingIntent.getBroadcast(
                context,
                id,
                Intent(context, SpeedTrackerUpdateReceiver::class.java).putExtra("version", version),
                PendingIntent.FLAG_UPDATE_CURRENT or mutable,
            )
            session.commit(result.intentSender)
        }
    }
}

/** The package installer's answer: ask the user, or say why it failed. */
class SpeedTrackerUpdateReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        val version = intent.getStringExtra("version") ?: ""

        when (intent.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE)) {
            PackageInstaller.STATUS_PENDING_USER_ACTION -> {
                @Suppress("DEPRECATION")
                val confirm = intent.getParcelableExtra<Intent>(Intent.EXTRA_INTENT)
                confirm?.let { context.startActivity(it.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)) }
            }
            PackageInstaller.STATUS_SUCCESS -> Unit
            // Cancelled by the user: the download is still there.
            PackageInstaller.STATUS_FAILURE_ABORTED -> SpeedTrackerUpdates.send("ready", version, 100)
            PackageInstaller.STATUS_FAILURE_CONFLICT, PackageInstaller.STATUS_FAILURE_INCOMPATIBLE ->
                SpeedTrackerUpdates.send("failed", version, error = "This version can't replace the one installed")
            else -> SpeedTrackerUpdates.send(
                "failed",
                version,
                error = intent.getStringExtra(PackageInstaller.EXTRA_STATUS_MESSAGE) ?: "The update could not be installed",
            )
        }
    }
}
