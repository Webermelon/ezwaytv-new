/*
 * DigitalOcean Spaces links moved to the Spaces CDN, the same rule as App\Support\Cdn on the server:
 *   https://sfo3.digitaloceanspaces.com/ezwaynetwork/x.jpg  →  https://ezwaynetwork.sfo3.cdn.digitaloceanspaces.com/x.jpg
 *   https://ezwayi.sfo3.digitaloceanspaces.com/x.webp       →  https://ezwayi.sfo3.cdn.digitaloceanspaces.com/x.webp
 * The server already does this for everything it sends (UseSpacesCdn). spacesCdn() (vite.config.ts) applies it
 * to links written into the app's own code and CSS when it is built; cdn() is there for any other link.
 */
const SIGNED = /[?&](X-Amz-[A-Za-z]+|Signature|AWSAccessKeyId)=/;

export function cdn(url) {
    if (!url || !url.includes('digitaloceanspaces.com') || SIGNED.test(url)) return url;
    const out = url.replace(/^(https?:)?\/\/([a-z]{2,4}\d)\.digitaloceanspaces\.com\/([a-z0-9][a-z0-9-]{1,61}[a-z0-9])(?=\/|$|\?|#)/i, 'https://$3.$2.digitaloceanspaces.com');
    if (out.includes('.cdn.digitaloceanspaces.com')) return out;
    return out.replace(/^(https?:)?\/\/([a-z0-9-]+)\.([a-z]{2,4}\d)\.digitaloceanspaces\.com/i, 'https://$2.$3.cdn.digitaloceanspaces.com');
}

/** Every Spaces link in a piece of text. */
export const cdnInText = (text) => text.replace(/https?:\/\/[a-z0-9.-]*digitaloceanspaces\.com[^\s"'`<>)\\]*/gi, (m) => cdn(m));

/** Vite plugin: Spaces links in the site's own JS and CSS go to the CDN when it is built. */
export function spacesCdn() {
    return {
        name: 'ezway-spaces-cdn',
        enforce: 'pre',
        transform(code, id) {
            if (id.includes('node_modules') || !/\.(m?[jt]sx?|css)$/.test(id.split('?')[0]) || !code.includes('digitaloceanspaces.com')) return null;
            return { code: cdnInText(code), map: null };
        },
    };
}
