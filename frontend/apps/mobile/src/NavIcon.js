import React from 'react';
import { View } from 'react-native';

/**
 * The web sidebar's line icons (web/src/components/ui → Icon), drawn with views on the same 24×24 grid.
 * `l` is a connected line through x,y pairs, `c` a circle (cx, cy, r), `r` a rounded rectangle (x, y, width, height, radius).
 */
const SHAPES = {
    overview: [['l', 3, 10, 12, 3, 21, 10], ['l', 3, 10, 3, 21, 9, 21, 9, 15, 15, 15, 15, 21, 21, 21, 21, 10]],
    users: [['c', 10, 7, 4], ['l', 4, 21, 4, 18, 5.5, 16, 8, 15, 12, 15, 14.5, 16, 16, 18, 16, 21], ['l', 20, 8, 20, 14], ['l', 17, 11, 23, 11]],
    roles: [['l', 12, 3, 20, 6, 20, 11, 18.5, 16, 16, 19, 12, 21, 8, 19, 5.5, 16, 4, 11, 4, 6, 12, 3], ['l', 9, 12, 11, 14, 15, 10]],
    permissions: [['c', 8, 15, 4], ['l', 11, 12, 19, 4, 22, 7, 14, 15], ['l', 17, 7, 20, 10]],
    modules: [['r', 3, 3, 7, 7, 1], ['r', 14, 3, 7, 7, 1], ['r', 3, 14, 7, 7, 1], ['r', 14, 14, 7, 7, 1]],
    audit: [['c', 12, 12, 9], ['l', 12, 7, 12, 12, 15, 14]],
    settings: [['c', 12, 12, 3], ['c', 12, 12, 7], ['l', 12, 2, 12, 5], ['l', 12, 19, 12, 22], ['l', 2, 12, 5, 12], ['l', 19, 12, 22, 12], ['l', 4.9, 4.9, 7, 7], ['l', 17, 17, 19.1, 19.1], ['l', 19.1, 4.9, 17, 7], ['l', 7, 17, 4.9, 19.1]],
    admin: [['r', 3, 7, 18, 13, 2], ['l', 9, 7, 9, 5, 11, 3, 13, 3, 15, 5, 15, 7], ['l', 3, 13, 21, 13]],
    lock: [['r', 4, 11, 16, 10, 2], ['l', 8, 11, 8, 7, 9.5, 4, 12, 3, 14.5, 4, 16, 7, 16, 11]],
    bank: [['l', 3, 9, 12, 3, 21, 9], ['l', 5, 9, 5, 18], ['l', 9.5, 9, 9.5, 18], ['l', 14.5, 9, 14.5, 18], ['l', 19, 9, 19, 18], ['l', 3, 21, 21, 21]],
    close: [['l', 18, 6, 6, 18], ['l', 6, 6, 18, 18]],
    chevronDown: [['l', 6, 9, 12, 15, 18, 9]],
    chevronRight: [['l', 9, 6, 15, 12, 9, 18]],
    back: [['l', 19, 12, 5, 12], ['l', 11, 6, 5, 12, 11, 18]],
    filter: [['l', 3, 5, 21, 5, 14, 13, 14, 20, 10, 18, 10, 13, 3, 5]],
    reports: [['l', 5, 20, 5, 12], ['l', 12, 20, 12, 5], ['l', 19, 20, 19, 9]],
    menu: [['l', 4, 7, 20, 7], ['l', 4, 12, 20, 12], ['l', 4, 17, 20, 17]],
    collapse: [['r', 3, 4, 18, 16, 2], ['l', 9, 4, 9, 20]],
    bell: [['l', 6, 17, 6, 11, 8, 6, 12, 4, 16, 6, 18, 11, 18, 17, 6, 17], ['l', 10, 20, 14, 20]],
};

export default function NavIcon({ name, color, size = 18, strokeWidth = 1.6 }) {
    const scale = size / 24;

    return <View style={{ width: size, height: size }}>
        {(SHAPES[name] ?? []).flatMap(([kind, ...values], index) => {
            if (kind === 'c') {
                const [cx, cy, r] = values.map((value) => value * scale);
                return <View key={index} style={{ position: 'absolute', left: cx - r, top: cy - r, width: r * 2, height: r * 2, borderRadius: r, borderWidth: strokeWidth, borderColor: color }} />;
            }
            if (kind === 'r') {
                const [left, top, width, height, borderRadius] = values.map((value) => value * scale);
                return <View key={index} style={{ position: 'absolute', left, top, width, height, borderRadius, borderWidth: strokeWidth, borderColor: color }} />;
            }
            const points = values.map((value) => value * scale);
            return Array.from({ length: points.length / 2 - 1 }, (_, segment) => {
                const [x1, y1, x2, y2] = points.slice(segment * 2, segment * 2 + 4);
                const length = Math.hypot(x2 - x1, y2 - y1) + strokeWidth;
                return <View key={`${index}-${segment}`} style={{ position: 'absolute', left: (x1 + x2 - length) / 2, top: (y1 + y2 - strokeWidth) / 2, width: length, height: strokeWidth, borderRadius: strokeWidth / 2, backgroundColor: color, transform: [{ rotate: `${Math.atan2(y2 - y1, x2 - x1)}rad` }] }} />;
            });
        })}
    </View>;
}
