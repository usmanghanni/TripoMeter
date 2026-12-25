package com.app.plugins.speedtracker.ui

import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.tween
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.unit.dp
import com.nativephp.mobile.ui.nativerender.NativeUINode
import com.nativephp.plugins.native_ui.NativeUITheme

/** `<native:speed-dial>`: a 270 degree gauge, open at the bottom. */
object SpeedDialRenderer {
    private const val START_DEGREES = 135f
    private const val SWEEP_DEGREES = 270f

    @Composable
    fun Render(node: NativeUINode, modifier: Modifier) {
        val props = node.props
        val theme = if (isSystemInDarkTheme()) NativeUITheme.dark else NativeUITheme.light
        val limit = props.getFloat("limit", 0f).coerceIn(0f, 1f)
        val strokeWidth = props.getFloat("stroke", 12f)
        val label = props.getString("a11y_label", "")
        // Fixes arrive once a second; glide between them.
        val value by animateFloatAsState(
            targetValue = props.getFloat("value", 0f).coerceIn(0f, 1f),
            animationSpec = tween(durationMillis = 700),
            label = "speed_dial",
        )

        val track = theme.outline
        val fill = if (props.getBool("over", false)) theme.destructive else theme.primary
        val mark = theme.onSurface

        Canvas(modifier = if (label.isEmpty()) modifier else modifier.semantics { contentDescription = label }) {
            val stroke = strokeWidth.dp.toPx()
            val diameter = minOf(size.width, size.height) - stroke
            val topLeft = Offset((size.width - diameter) / 2f, (size.height - diameter) / 2f)
            val arc = Size(diameter, diameter)

            drawArc(track, START_DEGREES, SWEEP_DEGREES, false, topLeft, arc, style = Stroke(stroke, cap = StrokeCap.Round))

            if (value > 0.002f) {
                drawArc(fill, START_DEGREES, SWEEP_DEGREES * value, false, topLeft, arc, style = Stroke(stroke, cap = StrokeCap.Round))
            }

            if (limit > 0f) {
                drawArc(mark, START_DEGREES + SWEEP_DEGREES * limit - 1f, 2f, false, topLeft, arc, style = Stroke(stroke * 1.5f, cap = StrokeCap.Butt))
            }
        }
    }
}
