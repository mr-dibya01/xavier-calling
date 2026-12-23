package com.xavier.employee_app

import android.Manifest
import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.media.ExifInterface
import android.net.Uri
import android.os.Build
import android.provider.MediaStore
import androidx.core.content.FileProvider
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.ByteArrayOutputStream
import java.io.File

class MainActivity : FlutterActivity() {
    private val channelName = "com.xavier.employee_app/phone"
    private val mediaChannelName = "com.xavier.employee_app/media"
    private val reqCallPhone = 9104
    private val reqPickGallery = 9105
    private val reqPickCamera = 9106

    private var pendingPhone: String? = null
    private var pendingResult: MethodChannel.Result? = null
    private var pendingMediaResult: MethodChannel.Result? = null
    private var cameraTempFile: File? = null
    private var cameraUri: Uri? = null

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, channelName).setMethodCallHandler { call, result ->
            if (call.method == "placeSimCall") {
                val raw = call.argument<String>("phone")?.trim() ?: ""
                val clean = normalizePhone(raw)
                if (clean == null) {
                    result.error("INVALID_PHONE", "Valid student phone number is missing.", null)
                    return@setMethodCallHandler
                }
                if (Build.VERSION.SDK_INT < Build.VERSION_CODES.M ||
                    checkSelfPermission(Manifest.permission.CALL_PHONE) == PackageManager.PERMISSION_GRANTED
                ) {
                    launchCallIntent(clean, direct = true, result = result)
                } else {
                    pendingResult?.error("CANCELLED", "Another call permission request replaced this one.", null)
                    pendingPhone = clean
                    pendingResult = result
                    requestPermissions(arrayOf(Manifest.permission.CALL_PHONE), reqCallPhone)
                }
            } else {
                result.notImplemented()
            }
        }

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, mediaChannelName).setMethodCallHandler { call, result ->
            if (call.method == "pickPhoto") {
                val source = call.argument<String>("source")?.lowercase()?.trim() ?: "gallery"
                launchPhotoPicker(source, result)
            } else {
                result.notImplemented()
            }
        }
    }

    private fun launchPhotoPicker(source: String, result: MethodChannel.Result) {
        pendingMediaResult?.success(null)
        pendingMediaResult = result
        cleanupCameraTemp()

        if (source == "camera") {
            try {
                val dir = File(cacheDir, "avatars").apply { mkdirs() }
                val tempFile = File.createTempFile("cam_", ".jpg", dir)
                val uri = FileProvider.getUriForFile(
                    this,
                    "${applicationContext.packageName}.fileprovider",
                    tempFile,
                )
                cameraTempFile = tempFile
                cameraUri = uri
                val intent = Intent(MediaStore.ACTION_IMAGE_CAPTURE).apply {
                    putExtra(MediaStore.EXTRA_OUTPUT, uri)
                    addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION or Intent.FLAG_GRANT_READ_URI_PERMISSION)
                }
                @Suppress("DEPRECATION")
                startActivityForResult(intent, reqPickCamera)
            } catch (e: Exception) {
                cleanupCameraTemp()
                pendingMediaResult = null
                result.error("CAMERA_UNAVAILABLE", "Camera app could not be opened.", null)
            }
            return
        }

        val primaryIntent = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            Intent(MediaStore.ACTION_PICK_IMAGES).apply { type = "image/*" }
        } else {
            Intent(Intent.ACTION_GET_CONTENT).apply {
                type = "image/*"
                addCategory(Intent.CATEGORY_OPENABLE)
            }
        }
        try {
            @Suppress("DEPRECATION")
            startActivityForResult(primaryIntent, reqPickGallery)
        } catch (_: ActivityNotFoundException) {
            try {
                val fallback = Intent(Intent.ACTION_GET_CONTENT).apply {
                    type = "image/*"
                    addCategory(Intent.CATEGORY_OPENABLE)
                }
                @Suppress("DEPRECATION")
                startActivityForResult(fallback, reqPickGallery)
            } catch (_: Exception) {
                pendingMediaResult = null
                result.error("GALLERY_UNAVAILABLE", "No photo picker found on this device.", null)
            }
        }
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode != reqPickGallery && requestCode != reqPickCamera) return

        val callback = pendingMediaResult
        pendingMediaResult = null
        val tempFile = cameraTempFile
        val capturedUri = cameraUri
        cameraTempFile = null
        cameraUri = null

        if (callback == null) {
            tempFile?.delete()
            return
        }

        if (resultCode != Activity.RESULT_OK) {
            tempFile?.delete()
            callback.success(null)
            return
        }

        val sourceUri = if (requestCode == reqPickCamera) capturedUri else data?.data
        if (sourceUri == null) {
            tempFile?.delete()
            callback.success(null)
            return
        }

        Thread {
            try {
                val jpegBytes = decodeAndCompressAvatar(sourceUri, tempFile)
                runOnUiThread {
                    if (jpegBytes == null) {
                        callback.error("DECODE_FAILED", "Selected photo could not be processed.", null)
                    } else {
                        callback.success(jpegBytes)
                    }
                }
            } catch (_: Exception) {
                runOnUiThread {
                    callback.error("DECODE_FAILED", "Could not read selected photo.", null)
                }
            } finally {
                tempFile?.delete()
            }
        }.start()
    }

    private fun decodeAndCompressAvatar(uri: Uri, tempFile: File?): ByteArray? {
        val orientation = readExifOrientation(uri, tempFile)

        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        contentResolver.openInputStream(uri)?.use { stream ->
            BitmapFactory.decodeStream(stream, null, bounds)
        }
        if (bounds.outWidth <= 0 || bounds.outHeight <= 0) return null

        var sampleSize = 1
        while (bounds.outWidth / sampleSize > 1024 || bounds.outHeight / sampleSize > 1024) {
            sampleSize *= 2
        }

        val decodeOpts = BitmapFactory.Options().apply { inSampleSize = sampleSize }
        val decoded = contentResolver.openInputStream(uri)?.use { stream ->
            BitmapFactory.decodeStream(stream, null, decodeOpts)
        } ?: return null

        val oriented = applyOrientation(decoded, orientation)
        val maxDim = maxOf(oriented.width, oriented.height)
        val scaled = if (maxDim > 512) {
            val scale = 512f / maxDim.toFloat()
            val nw = (oriented.width * scale).toInt().coerceAtLeast(1)
            val nh = (oriented.height * scale).toInt().coerceAtLeast(1)
            Bitmap.createScaledBitmap(oriented, nw, nh, true).also {
                if (it !== oriented) oriented.recycle()
            }
        } else {
            oriented
        }

        val out = ByteArrayOutputStream()
        scaled.compress(Bitmap.CompressFormat.JPEG, 85, out)
        scaled.recycle()
        return out.toByteArray()
    }

    private fun readExifOrientation(uri: Uri, tempFile: File?): Int {
        return try {
            val exif = if (tempFile != null && tempFile.exists()) {
                ExifInterface(tempFile.absolutePath)
            } else if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.N) {
                contentResolver.openInputStream(uri)?.use { ExifInterface(it) }
            } else {
                null
            }
            exif?.getAttributeInt(
                ExifInterface.TAG_ORIENTATION,
                ExifInterface.ORIENTATION_NORMAL,
            ) ?: ExifInterface.ORIENTATION_NORMAL
        } catch (_: Exception) {
            ExifInterface.ORIENTATION_NORMAL
        }
    }

    private fun applyOrientation(bitmap: Bitmap, orientation: Int): Bitmap {
        val matrix = Matrix()
        when (orientation) {
            ExifInterface.ORIENTATION_ROTATE_90 -> matrix.postRotate(90f)
            ExifInterface.ORIENTATION_ROTATE_180 -> matrix.postRotate(180f)
            ExifInterface.ORIENTATION_ROTATE_270 -> matrix.postRotate(270f)
            ExifInterface.ORIENTATION_FLIP_HORIZONTAL -> matrix.preScale(-1f, 1f)
            ExifInterface.ORIENTATION_FLIP_VERTICAL -> matrix.preScale(1f, -1f)
            ExifInterface.ORIENTATION_TRANSPOSE -> {
                matrix.postRotate(90f)
                matrix.preScale(-1f, 1f)
            }
            ExifInterface.ORIENTATION_TRANSVERSE -> {
                matrix.postRotate(270f)
                matrix.preScale(-1f, 1f)
            }
            else -> return bitmap
        }
        val rotated = Bitmap.createBitmap(bitmap, 0, 0, bitmap.width, bitmap.height, matrix, true)
        if (rotated !== bitmap) bitmap.recycle()
        return rotated
    }

    private fun cleanupCameraTemp() {
        cameraTempFile?.delete()
        cameraTempFile = null
        cameraUri = null
    }

    override fun onRequestPermissionsResult(
        requestCode: Int,
        permissions: Array<out String>,
        grantResults: IntArray,
    ) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode != reqCallPhone) return
        val phone = pendingPhone
        val result = pendingResult
        pendingPhone = null
        pendingResult = null
        if (phone == null || result == null) return
        val granted = grantResults.isNotEmpty() && grantResults[0] == PackageManager.PERMISSION_GRANTED
        launchCallIntent(phone, direct = granted, result = result)
    }

    private fun normalizePhone(raw: String): String? {
        val cleaned = raw.replace(Regex("[^0-9+]"), "")
        val digits = cleaned.replace("+", "")
        if (digits.length < 7) return null
        if (digits.length == 10 && !cleaned.startsWith("+")) {
            return "+91$digits"
        }
        return if (cleaned.startsWith("+")) cleaned else "+$digits"
    }

    private fun launchCallIntent(phone: String, direct: Boolean, result: MethodChannel.Result) {
        val uri = Uri.parse("tel:$phone")
        if (direct) {
            try {
                startActivity(Intent(Intent.ACTION_CALL, uri))
                result.success("called")
                return
            } catch (_: SecurityException) {
            } catch (_: ActivityNotFoundException) {
            }
        }
        try {
            startActivity(Intent(Intent.ACTION_DIAL, uri))
            result.success("dialer")
        } catch (_: ActivityNotFoundException) {
            result.error("UNAVAILABLE", "No phone app found on this device.", null)
        }
    }
}
