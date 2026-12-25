import SwiftUI

/// `<native:speed-dial>`: a 270 degree gauge, open at the bottom.
struct SpeedDialRenderer: View {
    let node: NativeUINode

    @ObservedObject private var themeStore = NativeUITheme.shared
    @Environment(\.colorScheme) private var colorScheme

    private static let sweep = 0.75

    var body: some View {
        let theme = themeStore.resolve(for: colorScheme)
        let props = node.props
        let value = min(max(Double(props.getFloat("value")), 0), 1)
        let limit = min(max(Double(props.getFloat("limit")), 0), 1)
        let stroke = CGFloat(props.getFloat("stroke", default: 12))
        let fill: Color = props.getBool("over") ? theme.destructive : theme.primary

        ZStack {
            Circle()
                .trim(from: 0, to: Self.sweep)
                .stroke(theme.outline, style: StrokeStyle(lineWidth: stroke, lineCap: .round))
            Circle()
                .trim(from: 0, to: max(0.0001, Self.sweep * value))
                .stroke(fill, style: StrokeStyle(lineWidth: stroke, lineCap: .round))
                .opacity(value > 0.002 ? 1 : 0)
                // Fixes arrive once a second; glide between them.
                .animation(.easeOut(duration: 0.7), value: value)
            if limit > 0 {
                Circle()
                    .trim(from: Self.sweep * limit - 0.003, to: Self.sweep * limit + 0.003)
                    .stroke(theme.onSurface, style: StrokeStyle(lineWidth: stroke * 1.5, lineCap: .butt))
            }
        }
        .rotationEffect(.degrees(135))
        .padding(stroke / 2)
        .aspectRatio(1, contentMode: .fit)
        .accessibilityElement()
        .accessibilityLabel(props.getString("a11y_label"))
    }
}
