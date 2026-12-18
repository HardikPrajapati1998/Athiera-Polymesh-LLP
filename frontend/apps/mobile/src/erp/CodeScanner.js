import React, { useRef, useState } from 'react';
import { Linking, Text, View } from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { Button, Sheet } from '../components.js';
import { useTheme } from '../theme.js';

const BARCODE_TYPES = ['qr', 'code128', 'code39', 'code93', 'ean13', 'ean8', 'upc_a', 'itf14', 'codabar', 'datamatrix', 'pdf417'];

/** Camera view that reports the first barcode or QR code it reads. */
function ScannerSheet({ onScanned, onClose }) {
    const { colors } = useTheme();
    const [permission, requestPermission] = useCameraPermissions();
    const done = useRef(false);

    /** The camera reports the same code on every frame, so only the first read is used. */
    function read({ data }) {
        const code = String(data ?? '').trim();
        if (done.current || !code) return;
        done.current = true;
        onScanned(code);
    }

    return <Sheet visible title="Scan code" onClose={onClose}>
        {permission?.granted ? <>
            <View style={{ height: 360, borderRadius: 20, overflow: 'hidden', backgroundColor: '#000' }}>
                <CameraView style={{ flex: 1 }} facing="back" barcodeScannerSettings={{ barcodeTypes: BARCODE_TYPES }} onBarcodeScanned={read} />
            </View>
            <Text style={{ color: colors.muted, textAlign: 'center' }}>Point the camera at the barcode or QR code on the label.</Text>
        </> : permission ? <>
            <Text style={{ color: colors.text, textAlign: 'center' }}>Camera access is needed to scan codes. You can also close this and type the code.</Text>
            <Button title={permission.canAskAgain ? 'Allow camera' : 'Open settings'} onPress={() => (permission.canAskAgain ? requestPermission() : Linking.openSettings())} />
        </> : null}
    </Sheet>;
}

/** Button that opens the scanner and hands the code back to a form field. */
export default function ScanButton({ onScanned }) {
    const [open, setOpen] = useState(false);
    return <>
        <Button small variant="secondary" title="📷 Scan with camera" onPress={() => setOpen(true)} />
        {open ? <ScannerSheet onClose={() => setOpen(false)} onScanned={(code) => { setOpen(false); onScanned(code); }} /> : null}
    </>;
}
