import MapKit
import SwiftUI

/// What PHP asked the map to show (see the TripMap element).
private struct TripMapState: Equatable {
    var route = ""
    var trail = ""
    var segments = ""
    var destination = ""
    var latitude: Double?
    var longitude: Double?
    var heading: Double?
    var follow = false
    var interactive = false
    var embedded = false
    var insetTop: CGFloat = 0
    var insetBottom: CGFloat = 0
    var insetLeft: CGFloat = 0
    var insetRight: CGFloat = 0

    var position: CLLocationCoordinate2D? {
        guard let latitude, let longitude else { return nil }

        return CLLocationCoordinate2D(latitude: latitude, longitude: longitude)
    }
}

/// `<native:trip-map>` on iOS: Apple Maps, no API key.
struct TripMapRenderer: View {
    let node: NativeUINode

    @Environment(\.colorScheme) private var colorScheme
    @State private var isMoved = false
    @StateObject private var controller = TripMapController()

    var body: some View {
        let props = node.props
        let state = TripMapState(
            route: props.getString("route"),
            trail: props.getString("trail"),
            segments: props.getString("segments"),
            destination: props.getString("destination"),
            latitude: Double(props.getString("latitude")),
            longitude: Double(props.getString("longitude")),
            heading: Double(props.getString("heading")),
            follow: props.getBool("follow"),
            interactive: props.getBool("interactive"),
            embedded: props.getBool("embedded"),
            insetTop: CGFloat(props.getFloat("inset_top")),
            insetBottom: CGFloat(props.getFloat("inset_bottom")),
            insetLeft: CGFloat(props.getFloat("inset_left")),
            insetRight: CGFloat(props.getFloat("inset_right"))
        )
        let appearance = props.getString("appearance", default: "system")
        let dark = appearance == "dark" || (appearance != "light" && colorScheme == .dark)

        TripMapView(state: state, dark: dark, controller: controller, isMoved: $isMoved)
            .overlay(alignment: .topTrailing) {
                if state.interactive {
                    VStack(alignment: .trailing, spacing: 8) {
                        button("plus", "Zoom in") { controller.zoom(by: 0.5) }
                        button("minus", "Zoom out") { controller.zoom(by: 2) }
                        if isMoved {
                            button("location.fill", state.follow ? "Follow me again" : "Show the whole route") {
                                isMoved = false
                                controller.recenter()
                            }
                        }
                    }
                    .padding(.top, state.insetTop + 12)
                    .padding(.trailing, state.insetRight + 12)
                }
            }
            // A still map lets taps through to the element's own @press.
            .allowsHitTesting(state.interactive)
            .accessibilityLabel(props.getString("a11y_label", default: "Map"))
    }

    private func button(_ symbol: String, _ label: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Image(systemName: symbol)
                .font(.system(size: 18, weight: .semibold))
                .frame(width: 48, height: 48)
                .background(.regularMaterial, in: Circle())
        }
        .accessibilityLabel(label)
    }
}

private final class ColouredLine: MKPolyline {
    var colour: UIColor = .systemBlue
    var width: CGFloat = 5
}

private final class PinAnnotation: MKPointAnnotation {
    var colour: UIColor = .systemRed
}

private final class PositionAnnotation: MKPointAnnotation {}

private final class TripMapController: NSObject, ObservableObject, MKMapViewDelegate {
    static let followDistance = 900.0

    weak var map: MKMapView?
    var onMoved: (() -> Void)?

    private var state = TripMapState()
    private var isPlaced = false
    private var isMoved = false
    private var distance = TripMapController.followDistance
    private let position = PositionAnnotation()

    func show(_ next: TripMapState, on map: MKMapView, isMoved: Bool) {
        self.isMoved = isMoved
        let before = state
        state = next

        if before.route != next.route || before.trail != next.trail || before.segments != next.segments || before.destination != next.destination {
            redraw(map)
        }

        if let coordinate = next.position {
            position.coordinate = coordinate
            if !map.annotations.contains(where: { $0 === position }) {
                map.addAnnotation(position)
            }
        } else {
            map.removeAnnotation(position)
        }

        place(map, animated: isPlaced)
        turnArrow(map)
    }

    func zoom(by factor: Double) {
        guard let map else { return }

        if state.follow && !isMoved {
            distance = min(max(distance * factor, 150), 4_000_000)
            place(map, animated: true)
        } else {
            var region = map.region
            region.span.latitudeDelta = min(region.span.latitudeDelta * factor, 170)
            region.span.longitudeDelta = min(region.span.longitudeDelta * factor, 350)
            map.setRegion(region, animated: true)
            onMoved?()
        }
    }

    func recenter() {
        isMoved = false
        isPlaced = false
        distance = Self.followDistance
        if let map { place(map, animated: true) }
    }

    private func redraw(_ map: MKMapView) {
        map.removeOverlays(map.overlays)
        map.removeAnnotations(map.annotations.filter { $0 is PinAnnotation })

        add(Self.decode(state.route), .systemBlue, 7, to: map)
        add(Self.decode(state.trail), .systemOrange, 4, to: map)

        let segments = Self.segments(state.segments)
        for (points, colour) in segments {
            add(points, colour, 5, to: map)
        }

        pin(segments.first?.0.first, .systemGreen, to: map)
        pin(segments.last?.0.last, .label, to: map)

        let place = state.destination.split(separator: ",").compactMap { Double($0) }
        if place.count == 2 {
            pin(CLLocationCoordinate2D(latitude: place[0], longitude: place[1]), .systemRed, to: map)
        }
    }

    private func add(_ points: [CLLocationCoordinate2D], _ colour: UIColor, _ width: CGFloat, to map: MKMapView) {
        guard points.count > 1 else { return }

        let line = ColouredLine(coordinates: points, count: points.count)
        line.colour = colour
        line.width = width
        map.addOverlay(line, level: .aboveRoads)
    }

    private func pin(_ coordinate: CLLocationCoordinate2D?, _ colour: UIColor, to map: MKMapView) {
        guard let coordinate else { return }

        let pin = PinAnnotation()
        pin.coordinate = coordinate
        pin.colour = colour
        map.addAnnotation(pin)
    }

    private func place(_ map: MKMapView, animated: Bool) {
        guard !isMoved else { return }

        map.layoutMargins = UIEdgeInsets(top: state.insetTop, left: state.insetLeft, bottom: state.insetBottom, right: state.insetRight)

        if state.follow {
            guard let coordinate = state.position else { return }

            let camera = MKMapCamera(
                lookingAtCenter: coordinate,
                fromDistance: distance,
                pitch: 45,
                heading: state.heading ?? map.camera.heading
            )
            map.setCamera(camera, animated: animated)
            isPlaced = true

            return
        }

        guard !isPlaced, map.bounds.width > 0 else { return }

        var area = map.overlays.reduce(MKMapRect.null) { $0.union($1.boundingMapRect) }
        for annotation in map.annotations {
            area = area.union(MKMapRect(origin: MKMapPoint(annotation.coordinate), size: MKMapSize(width: 1, height: 1)))
        }

        guard !area.isNull else { return }

        map.setVisibleMapRect(area, edgePadding: UIEdgeInsets(top: 36, left: 36, bottom: 36, right: 36), animated: false)
        isPlaced = true
    }

    private func turnArrow(_ map: MKMapView) {
        guard let view = map.view(for: position) else { return }

        let degrees = (state.heading ?? 0) - map.camera.heading
        view.transform = CGAffineTransform(rotationAngle: CGFloat(degrees * .pi / 180))
    }

    // MARK: - MKMapViewDelegate

    func mapView(_ mapView: MKMapView, rendererFor overlay: MKOverlay) -> MKOverlayRenderer {
        guard let line = overlay as? ColouredLine else { return MKOverlayRenderer(overlay: overlay) }

        let renderer = MKPolylineRenderer(polyline: line)
        renderer.strokeColor = line.colour
        renderer.lineWidth = line.width
        renderer.lineCap = .round
        renderer.lineJoin = .round

        return renderer
    }

    func mapView(_ mapView: MKMapView, viewFor annotation: MKAnnotation) -> MKAnnotationView? {
        if annotation is PositionAnnotation {
            let view = MKAnnotationView(annotation: annotation, reuseIdentifier: nil)
            view.image = UIImage(systemName: "location.north.fill", withConfiguration: UIImage.SymbolConfiguration(pointSize: 30, weight: .bold))?
                .withTintColor(.systemBlue, renderingMode: .alwaysOriginal)

            return view
        }

        if let pin = annotation as? PinAnnotation {
            let view = MKAnnotationView(annotation: annotation, reuseIdentifier: nil)
            view.image = UIImage(systemName: "circle.fill", withConfiguration: UIImage.SymbolConfiguration(pointSize: 14, weight: .bold))?
                .withTintColor(pin.colour, renderingMode: .alwaysOriginal)

            return view
        }

        return nil
    }

    func mapView(_ mapView: MKMapView, regionWillChangeAnimated animated: Bool) {
        let gestures = mapView.subviews.first?.gestureRecognizers ?? []

        if gestures.contains(where: { $0.state == .began || $0.state == .changed || $0.state == .ended }) {
            onMoved?()
        }
    }

    // MARK: - Decoding

    private static func segments(_ json: String) -> [([CLLocationCoordinate2D], UIColor)] {
        guard let data = json.data(using: .utf8),
              let list = try? JSONSerialization.jsonObject(with: data) as? [[String: String]] else { return [] }

        return list.map { (decode($0["p"] ?? ""), colour($0["c"] ?? "")) }
    }

    private static func colour(_ hex: String) -> UIColor {
        guard let value = UInt32(hex.dropFirst(), radix: 16) else { return .systemBlue }

        return UIColor(
            red: CGFloat((value >> 16) & 0xFF) / 255,
            green: CGFloat((value >> 8) & 0xFF) / 255,
            blue: CGFloat(value & 0xFF) / 255,
            alpha: 1
        )
    }

    /// Google encoded polyline, five decimals (App\Support\Polyline).
    private static func decode(_ encoded: String) -> [CLLocationCoordinate2D] {
        var points: [CLLocationCoordinate2D] = []
        var values = [0, 0]
        var axis = 0
        var bits = 0
        var shift = 0

        for byte in encoded.utf8 {
            let chunk = Int(byte) - 63
            bits |= (chunk & 0x1F) << shift
            shift += 5

            if chunk >= 0x20 {
                continue
            }

            values[axis] += bits & 1 == 1 ? ~(bits >> 1) : bits >> 1

            if axis == 1 {
                points.append(CLLocationCoordinate2D(latitude: Double(values[0]) / 1e5, longitude: Double(values[1]) / 1e5))
            }

            axis = 1 - axis
            bits = 0
            shift = 0
        }

        return points
    }
}

private struct TripMapView: UIViewRepresentable {
    let state: TripMapState
    let dark: Bool
    let controller: TripMapController
    @Binding var isMoved: Bool

    func makeUIView(context: Context) -> MKMapView {
        let map = MKMapView()
        map.delegate = controller
        map.showsCompass = false
        controller.map = map
        controller.onMoved = { DispatchQueue.main.async { isMoved = true } }

        return map
    }

    /// Inside a scrolling screen, dragging the map takes two fingers.
    private static func leaveOneFingerToTheScreen(_ view: UIView) {
        for case let pan as UIPanGestureRecognizer in view.gestureRecognizers ?? [] {
            pan.minimumNumberOfTouches = 2
        }
        view.subviews.forEach(leaveOneFingerToTheScreen)
    }

    func updateUIView(_ map: MKMapView, context: Context) {
        map.overrideUserInterfaceStyle = dark ? .dark : .light
        map.isScrollEnabled = state.interactive
        map.isZoomEnabled = state.interactive
        map.isRotateEnabled = state.interactive
        map.isPitchEnabled = state.interactive
        if state.embedded { Self.leaveOneFingerToTheScreen(map) }
        controller.show(state, on: map, isMoved: isMoved)
    }
}
