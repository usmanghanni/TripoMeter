package com.app.plugins.speedtracker.ui

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.Path
import android.os.Handler
import android.os.Looper
import android.view.Gravity
import android.view.MotionEvent
import androidx.compose.foundation.clickable
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.LifecycleOwner
import com.nativephp.mobile.ui.nativerender.NativeElementBridge
import com.nativephp.mobile.ui.nativerender.NativeUINode
import com.nativephp.plugins.native_ui.NativeUITheme
import org.json.JSONArray
import org.json.JSONObject
import org.maplibre.android.MapLibre
import org.maplibre.android.camera.CameraPosition
import org.maplibre.android.camera.CameraUpdateFactory
import org.maplibre.android.geometry.LatLng
import org.maplibre.android.geometry.LatLngBounds
import org.maplibre.android.maps.MapLibreMap
import org.maplibre.android.maps.MapLibreMapOptions
import org.maplibre.android.maps.MapView
import org.maplibre.android.maps.Style
import org.maplibre.android.style.expressions.Expression
import org.maplibre.android.style.layers.CircleLayer
import org.maplibre.android.style.layers.LineLayer
import org.maplibre.android.style.layers.PropertyFactory
import org.maplibre.android.style.layers.SymbolLayer
import org.maplibre.android.style.sources.GeoJsonSource

/** What PHP asked the map to show (see the TripMap element). */
private data class TripMapState(
    val route: String,
    val trail: String,
    val segments: String,
    val destination: String,
    val latitude: Double?,
    val longitude: Double?,
    val heading: Double?,
    val follow: Boolean,
    val interactive: Boolean,
    val dark: Boolean,
    val insetTop: Float,
    val insetBottom: Float,
    val insetLeft: Float,
    val insetRight: Float,
)

/** `<native:trip-map>` on Android: MapLibre with OpenFreeMap tiles, no API key. */
object TripMapRenderer {

    @Composable
    fun Render(node: NativeUINode, modifier: Modifier) {
        val props = node.props
        val systemDark = isSystemInDarkTheme()
        val state = TripMapState(
            route = props.getString("route", ""),
            trail = props.getString("trail", ""),
            segments = props.getString("segments", ""),
            destination = props.getString("destination", ""),
            latitude = props.getString("latitude", "").toDoubleOrNull(),
            longitude = props.getString("longitude", "").toDoubleOrNull(),
            heading = props.getString("heading", "").toDoubleOrNull(),
            follow = props.getBool("follow", false),
            interactive = props.getBool("interactive", false),
            dark = when (props.getString("appearance", "system")) {
                "dark" -> true
                "light" -> false
                else -> systemDark
            },
            insetTop = props.getFloat("inset_top", 0f),
            insetBottom = props.getFloat("inset_bottom", 0f),
            insetLeft = props.getFloat("inset_left", 0f),
            insetRight = props.getFloat("inset_right", 0f),
        )
        val label = props.getString("a11y_label", "Map")

        val context = LocalContext.current
        var isMoved by remember { mutableStateOf(false) }
        val controller = remember { TripMapController(context) { isMoved = it } }

        DisposableEffect(controller) {
            val lifecycle = (context as? LifecycleOwner)?.lifecycle
            val observer = LifecycleEventObserver { _, event -> controller.onLifecycle(event) }

            if (lifecycle != null) {
                // Replays the events up to the current state.
                lifecycle.addObserver(observer)
            } else {
                controller.onLifecycle(Lifecycle.Event.ON_START)
                controller.onLifecycle(Lifecycle.Event.ON_RESUME)
            }

            onDispose {
                lifecycle?.removeObserver(observer)
                controller.destroy()
            }
        }

        Box(modifier = modifier.clipToBounds().semantics { contentDescription = label }) {
            AndroidView(
                factory = { controller.mapView },
                modifier = Modifier.fillMaxSize(),
                update = { controller.show(state) },
            )

            if (state.interactive) {
                Column(
                    modifier = Modifier
                        .align(Alignment.TopEnd)
                        .padding(top = (state.insetTop + 12f).dp, end = (state.insetRight + 12f).dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp),
                    horizontalAlignment = Alignment.End,
                ) {
                    MapButton("+", "Zoom in", state.dark) { controller.zoomBy(1.0) }
                    MapButton("\u2212", "Zoom out", state.dark) { controller.zoomBy(-1.0) }
                    if (isMoved) {
                        MapButton("\u25CE", if (state.follow) "Follow me again" else "Show the whole route", state.dark) { controller.recenter() }
                    }
                }
            } else if (node.onPress != 0) {
                // Above the map, so taps open it and drags scroll the screen.
                Box(modifier = Modifier.fillMaxSize().clickable { NativeElementBridge.sendPressEvent(node.onPress, node.id) })
            }
        }
    }

    @Composable
    private fun MapButton(symbol: String, label: String, dark: Boolean, onClick: () -> Unit) {
        val theme = if (dark) NativeUITheme.dark else NativeUITheme.light

        Surface(
            onClick = onClick,
            modifier = Modifier.size(48.dp).semantics { contentDescription = label },
            shape = CircleShape,
            color = theme.surface,
            contentColor = theme.onSurface,
            shadowElevation = 3.dp,
        ) {
            Box(contentAlignment = Alignment.Center) {
                Text(text = symbol, fontSize = 22.sp)
            }
        }
    }
}

/**
 * Owns one MapView: applies changed state only, keeps the camera on the
 * driver until they move the map, and redraws after a style change.
 */
private class TripMapController(context: Context, private val onMoved: (Boolean) -> Unit) {

    private companion object {
        const val STYLE_LIGHT = "https://tiles.openfreemap.org/styles/liberty"
        const val STYLE_DARK = "https://tiles.openfreemap.org/styles/dark"
        const val RETRY_MS = 20_000L
        const val FOLLOW_ZOOM = 16.0
        const val FOLLOW_TILT = 45.0

        const val ROUTE_LIGHT = "#2563EB"
        const val ROUTE_DARK = "#60A5FA"
        const val TRAIL = "#F59E0B"

        const val EMPTY = """{"type":"FeatureCollection","features":[]}"""

        /** Shown when the tiles can't be reached, so the route still is. */
        fun blankStyle(dark: Boolean): String {
            val colour = if (dark) "#17191C" else "#ECEFEA"

            return """{"version":8,"sources":{},"layers":[{"id":"background","type":"background","paint":{"background-color":"$colour"}}]}"""
        }
    }

    private val density = context.resources.displayMetrics.density
    private val handler = Handler(Looper.getMainLooper())
    private val retry = Runnable { loadStyle() }

    val mapView: MapView

    private var map: MapLibreMap? = null
    private var style: Style? = null
    private var isStyleDark: Boolean? = null
    private var isBlank = false

    private var state: TripMapState? = null
    private var drawn: TripMapState? = null
    private var isMoved = false
    private var isPlaced = false
    private var followZoom = FOLLOW_ZOOM

    private var isStarted = false
    private var isResumed = false
    private var isDestroyed = false

    init {
        MapLibre.getInstance(context.applicationContext)
        // A texture, not a surface: it clips to rounded cards and scrolls cleanly.
        mapView = MapView(context, MapLibreMapOptions.createFromAttributes(context).textureMode(true))
        mapView.onCreate(null)
        // Inside a scrolling screen one finger scrolls it; from the second
        // finger on the gesture belongs to the map.
        mapView.setOnTouchListener { view, event ->
            if (event.actionMasked == MotionEvent.ACTION_POINTER_DOWN) {
                view.parent?.requestDisallowInterceptTouchEvent(true)
            }
            false
        }
        mapView.addOnDidFailLoadingMapListener { useBlankStyle() }
        mapView.getMapAsync { ready ->
            if (isDestroyed) {
                return@getMapAsync
            }

            map = ready
            ready.addOnCameraMoveStartedListener { reason ->
                if (reason == MapLibreMap.OnCameraMoveStartedListener.REASON_API_GESTURE) {
                    setMoved(true)
                }
            }
            state?.let { show(it) }
        }
    }

    fun onLifecycle(event: Lifecycle.Event) {
        when (event) {
            Lifecycle.Event.ON_START -> if (!isStarted) {
                isStarted = true
                mapView.onStart()
            }
            Lifecycle.Event.ON_RESUME -> if (!isResumed) {
                isResumed = true
                mapView.onResume()
            }
            Lifecycle.Event.ON_PAUSE -> if (isResumed) {
                isResumed = false
                mapView.onPause()
            }
            Lifecycle.Event.ON_STOP -> if (isStarted) {
                isStarted = false
                mapView.onStop()
            }
            else -> Unit
        }
    }

    fun destroy() {
        if (isDestroyed) {
            return
        }

        onLifecycle(Lifecycle.Event.ON_PAUSE)
        onLifecycle(Lifecycle.Event.ON_STOP)
        isDestroyed = true
        handler.removeCallbacks(retry)
        map = null
        style = null
        mapView.onDestroy()
    }

    fun show(next: TripMapState) {
        state = next
        val ready = map ?: return

        if (isStyleDark != next.dark) {
            isStyleDark = next.dark
            loadStyle()
        }

        val settings = ready.uiSettings
        settings.setAllGesturesEnabled(next.interactive)
        settings.isLogoEnabled = false
        settings.isCompassEnabled = false
        settings.attributionGravity = Gravity.BOTTOM or Gravity.START
        settings.setAttributionMargins(px(next.insetLeft + 8f), 0, 0, px(next.insetBottom + 8f))

        draw()
        moveCamera(animate = isPlaced)
    }

    fun zoomBy(amount: Double) {
        val ready = map ?: return

        if (state?.follow == true && !isMoved) {
            followZoom = (followZoom + amount).coerceIn(4.0, 19.0)
            moveCamera(animate = true)
        } else {
            setMoved(true)
            ready.animateCamera(CameraUpdateFactory.zoomBy(amount), 250)
        }
    }

    fun recenter() {
        followZoom = FOLLOW_ZOOM
        setMoved(false)
        isPlaced = false
        moveCamera(animate = true)
    }

    private fun setMoved(moved: Boolean) {
        if (isMoved != moved) {
            isMoved = moved
            onMoved(moved)
        }
    }

    private fun loadStyle() {
        val dark = isStyleDark ?: return
        style = null
        drawn = null
        isBlank = false
        map?.setStyle(Style.Builder().fromUri(if (dark) STYLE_DARK else STYLE_LIGHT)) { onStyle(it) }
    }

    private fun useBlankStyle() {
        if (isDestroyed || isBlank || style != null) {
            return
        }

        isBlank = true
        map?.setStyle(Style.Builder().fromJson(blankStyle(isStyleDark == true))) { onStyle(it) }
        handler.removeCallbacks(retry)
        handler.postDelayed(retry, RETRY_MS)
    }

    private fun onStyle(loaded: Style) {
        if (isDestroyed) {
            return
        }

        style = loaded
        drawn = null
        val dark = isStyleDark == true
        val round = arrayOf(PropertyFactory.lineCap("round"), PropertyFactory.lineJoin("round"))

        listOf("route", "trail", "segments", "pins", "position").forEach { loaded.addSource(GeoJsonSource(it, EMPTY)) }

        loaded.addImage("arrow", arrow(if (dark) ROUTE_DARK else ROUTE_LIGHT))
        loaded.addLayer(LineLayer("route-edge", "route").withProperties(PropertyFactory.lineColor("#FFFFFF"), PropertyFactory.lineWidth(10f), *round))
        loaded.addLayer(LineLayer("route-line", "route").withProperties(PropertyFactory.lineColor(if (dark) ROUTE_DARK else ROUTE_LIGHT), PropertyFactory.lineWidth(7f), *round))
        loaded.addLayer(LineLayer("trail-line", "trail").withProperties(PropertyFactory.lineColor(TRAIL), PropertyFactory.lineWidth(4f), *round))
        loaded.addLayer(LineLayer("segments-edge", "segments").withProperties(PropertyFactory.lineColor(if (dark) "#000000" else "#FFFFFF"), PropertyFactory.lineWidth(8f), *round))
        loaded.addLayer(LineLayer("segments-line", "segments").withProperties(PropertyFactory.lineColor(Expression.toColor(Expression.get("color"))), PropertyFactory.lineWidth(5f), *round))
        loaded.addLayer(
            CircleLayer("pins-circle", "pins").withProperties(
                PropertyFactory.circleColor(Expression.toColor(Expression.get("color"))),
                PropertyFactory.circleRadius(7f),
                PropertyFactory.circleStrokeColor("#FFFFFF"),
                PropertyFactory.circleStrokeWidth(3f),
            ),
        )
        loaded.addLayer(
            SymbolLayer("position-arrow", "position").withProperties(
                PropertyFactory.iconImage("arrow"),
                PropertyFactory.iconRotate(Expression.get("heading")),
                PropertyFactory.iconRotationAlignment("map"),
                PropertyFactory.iconAllowOverlap(true),
                PropertyFactory.iconIgnorePlacement(true),
            ),
        )

        draw()
    }

    /** Update the sources whose data changed. */
    private fun draw() {
        val target = style ?: return
        val now = state ?: return
        val before = drawn
        drawn = now

        if (before?.route != now.route) {
            source(target, "route", if (now.route.isEmpty()) EMPTY else collection(line(decode(now.route))))
        }

        if (before?.trail != now.trail) {
            source(target, "trail", if (now.trail.isEmpty()) EMPTY else collection(line(decode(now.trail))))
        }

        if (before?.segments != now.segments) {
            source(target, "segments", collection(segments(now.segments).joinToString(",") { (points, colour) -> line(points, colour) }))
        }

        if (before?.segments != now.segments || before.destination != now.destination) {
            val lines = segments(now.segments)
            val pins = listOfNotNull(
                lines.firstOrNull()?.first?.firstOrNull()?.let { point(it, "#16A34A") },
                lines.lastOrNull()?.first?.lastOrNull()?.let { point(it, "#111827") },
                place(now.destination)?.let { point(it, "#DC2626") },
            )
            source(target, "pins", collection(pins.joinToString(",")))
        }

        if (before?.latitude != now.latitude || before?.longitude != now.longitude || before?.heading != now.heading) {
            val position = position(now)
            source(target, "position", if (position == null) EMPTY else collection(point(position, "#000000", now.heading ?: 0.0)))
        }
    }

    private fun moveCamera(animate: Boolean) {
        val ready = map ?: return
        val now = state ?: return

        if (isMoved) {
            return
        }

        val top = px(now.insetTop)
        val bottom = px(now.insetBottom)
        val left = px(now.insetLeft)
        val right = px(now.insetRight)

        if (now.follow) {
            val position = position(now) ?: return
            val camera = CameraPosition.Builder()
                .target(position)
                .zoom(followZoom)
                .bearing(now.heading ?: ready.cameraPosition.bearing)
                .tilt(FOLLOW_TILT)
                // Extra room above, so more of the road ahead is in view.
                .padding(left.toDouble(), top + mapView.height * 0.2, right.toDouble(), bottom.toDouble())
                .build()
            val update = CameraUpdateFactory.newCameraPosition(camera)

            if (animate) {
                ready.easeCamera(update, 950, false)
            } else {
                ready.moveCamera(update)
            }
            isPlaced = true

            return
        }

        // A still map is framed once; it needs its size first.
        if (isPlaced) {
            return
        }

        if (mapView.width == 0 || mapView.height == 0) {
            mapView.post { if (!isDestroyed) moveCamera(animate) }

            return
        }

        val points = segments(now.segments).flatMap { it.first } +
            (if (now.route.isEmpty()) emptyList() else decode(now.route)) +
            listOfNotNull(position(now), place(now.destination))
        val margin = px(36f)

        if (points.distinct().size >= 2) {
            val bounds = LatLngBounds.Builder().includes(points).build()
            ready.moveCamera(CameraUpdateFactory.newLatLngBounds(bounds, margin + left, margin + top, margin + right, margin + bottom))
            isPlaced = true
        } else if (points.isNotEmpty()) {
            ready.moveCamera(CameraUpdateFactory.newLatLngZoom(points.first(), FOLLOW_ZOOM))
            isPlaced = true
        }
    }

    private fun source(target: Style, id: String, json: String) {
        target.getSourceAs<GeoJsonSource>(id)?.setGeoJson(json)
    }

    private fun position(state: TripMapState): LatLng? =
        if (state.latitude != null && state.longitude != null) LatLng(state.latitude, state.longitude) else null

    private fun place(text: String): LatLng? {
        val parts = text.split(",").mapNotNull { it.trim().toDoubleOrNull() }

        return if (parts.size == 2) LatLng(parts[0], parts[1]) else null
    }

    private fun segments(json: String): List<Pair<List<LatLng>, String>> {
        if (json.isEmpty()) {
            return emptyList()
        }

        val list = runCatching { JSONArray(json) }.getOrNull() ?: return emptyList()

        return (0 until list.length()).mapNotNull { index ->
            list.optJSONObject(index)?.let { decode(it.optString("p")) to it.optString("c", "#2563EB") }
        }
    }

    private fun collection(features: String): String = """{"type":"FeatureCollection","features":[$features]}"""

    private fun line(points: List<LatLng>, colour: String = "#000000"): String =
        points.joinToString(",", """{"type":"Feature","properties":{"color":${JSONObject.quote(colour)}},"geometry":{"type":"LineString","coordinates":[""", "]}}") {
            "[${it.longitude},${it.latitude}]"
        }

    private fun point(at: LatLng, colour: String, heading: Double = 0.0): String =
        """{"type":"Feature","properties":{"color":"$colour","heading":$heading},"geometry":{"type":"Point","coordinates":[${at.longitude},${at.latitude}]}}"""

    /** Google encoded polyline, five decimals (App\Support\Polyline). */
    private fun decode(encoded: String): List<LatLng> {
        val points = mutableListOf<LatLng>()
        var index = 0
        var latitude = 0
        var longitude = 0

        fun next(): Int {
            var bits = 0
            var shift = 0
            while (index < encoded.length) {
                val chunk = encoded[index++].code - 63
                bits = bits or ((chunk and 0x1F) shl shift)
                shift += 5
                if (chunk < 0x20) {
                    break
                }
            }

            return if (bits and 1 != 0) (bits shr 1).inv() else bits shr 1
        }

        while (index < encoded.length) {
            latitude += next()
            longitude += next()
            points.add(LatLng(latitude / 1e5, longitude / 1e5))
        }

        return points
    }

    private fun px(points: Float): Int = (points * density).toInt()

    /** The position marker: an arrow pointing north, turned by its layer. */
    private fun arrow(colour: String): Bitmap {
        val size = px(44f)
        val bitmap = Bitmap.createBitmap(size, size, Bitmap.Config.ARGB_8888)
        val canvas = Canvas(bitmap)
        val edge = size.toFloat()
        val path = Path().apply {
            moveTo(edge * 0.5f, edge * 0.1f)
            lineTo(edge * 0.84f, edge * 0.86f)
            lineTo(edge * 0.5f, edge * 0.68f)
            lineTo(edge * 0.16f, edge * 0.86f)
            close()
        }
        val paint = Paint(Paint.ANTI_ALIAS_FLAG)

        paint.style = Paint.Style.STROKE
        paint.strokeJoin = Paint.Join.ROUND
        paint.strokeWidth = edge * 0.14f
        paint.color = Color.WHITE
        canvas.drawPath(path, paint)
        paint.style = Paint.Style.FILL
        paint.color = Color.parseColor(colour)
        canvas.drawPath(path, paint)

        return bitmap
    }
}
