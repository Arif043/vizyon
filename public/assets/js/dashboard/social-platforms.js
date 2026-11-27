/** Recognises common platforms from a profile URL; unknown hosts still work, only without a suggestion. */
const PLATFORMS = {
    'instagram.com': 'Instagram', 'facebook.com': 'Facebook', 'linkedin.com': 'LinkedIn', 'youtube.com': 'YouTube',
    'youtu.be': 'YouTube', 'tiktok.com': 'TikTok', 'x.com': 'X', 'twitter.com': 'X', 'pinterest.com': 'Pinterest',
    'threads.net': 'Threads', 'threads.com': 'Threads', 'bsky.app': 'Bluesky', 'mastodon.social': 'Mastodon',
    'xing.com': 'XING', 'github.com': 'GitHub', 'vimeo.com': 'Vimeo', 'twitch.tv': 'Twitch', 'whatsapp.com': 'WhatsApp',
    'wa.me': 'WhatsApp', 't.me': 'Telegram', 'snapchat.com': 'Snapchat', 'spotify.com': 'Spotify', 'behance.net': 'Behance',
    'dribbble.com': 'Dribbble', 'tripadvisor.de': 'Tripadvisor', 'tripadvisor.com': 'Tripadvisor',
};

/** Host without `www.`, or '' while the URL is incomplete. */
export function profileHost(url) {
    try { return /^https?:\/\//i.test(url) ? new URL(url).hostname.replace(/^www\./, '') : ''; }
    catch { return ''; }
}

/** Known platform name for a URL, also for subdomains such as `de.linkedin.com`; otherwise null. */
export function platformName(url) {
    const host = profileHost(url);
    const match = Object.keys(PLATFORMS).find(domain => host === domain || host.endsWith(`.${domain}`));
    return match ? PLATFORMS[match] : null;
}
