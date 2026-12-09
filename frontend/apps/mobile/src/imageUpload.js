import { Platform } from 'react-native';
import * as ImageManipulator from 'expo-image-manipulator';
import * as ImagePicker from 'expo-image-picker';

const MAX_FILE_BYTES = 3 * 1024 * 1024;
const MAX_DATA_URI_LENGTH = 46000;
const allowedMimeTypes = ['image/png', 'image/jpeg', 'image/webp'];
const limits = { logo: { width: 768, height: 160 }, favicon: { width: 256, height: 256 } };

/** WebP can be encoded on Android only; iOS falls back to PNG (keeps transparency) then JPEG. */
const formats = Platform.OS === 'android' ? ['webp', 'jpeg'] : ['png', 'jpeg'];
const sizeSteps = [1, 0.75, 0.55, 0.4, 0.3];
const qualities = [0.82, 0.6, 0.4];

/**
 * Lets the user pick a PNG, JPEG or WebP image and returns a compact data URI that fits the
 * branding setting. Resolves to null when the picker is cancelled; throws an Error with a
 * user-readable message when the image is not acceptable.
 *
 * @param {'logo'|'favicon'} field
 * @returns {Promise<string|null>}
 */
export async function pickBrandImage(field) {
    const result = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], allowsEditing: false, quality: 1 });
    if (result.canceled || !result.assets?.length) return null;

    const asset = result.assets[0];
    const mimeType = (asset.mimeType ?? '').toLowerCase();
    const extensionAllowed = /\.(png|jpe?g|webp)$/i.test(asset.fileName ?? asset.uri ?? '');
    if ((mimeType && !allowedMimeTypes.includes(mimeType)) || (!mimeType && !extensionAllowed) || (asset.fileSize && asset.fileSize > MAX_FILE_BYTES)) {
        throw new Error('Choose a PNG, JPEG, or WebP image under 3 MB. SVG uploads are disabled for safety.');
    }

    const limit = limits[field];
    const baseScale = Math.min(1, limit.width / asset.width, limit.height / asset.height);

    for (const step of sizeSteps) {
        const width = Math.max(1, Math.round(asset.width * baseScale * step));
        const height = Math.max(1, Math.round(asset.height * baseScale * step));
        const context = ImageManipulator.ImageManipulator.manipulate(asset.uri);
        context.resize({ width, height });
        const rendered = await context.renderAsync();
        for (const format of formats) {
            for (const compress of qualities) {
                const saved = await rendered.saveAsync({ format, compress, base64: true });
                if (!saved.base64) continue;
                const dataUri = `data:image/${format};base64,${saved.base64}`;
                if (dataUri.length <= MAX_DATA_URI_LENGTH) return dataUri;
            }
        }
    }

    throw new Error('Image is too detailed to store safely. Use a simpler or smaller image.');
}
