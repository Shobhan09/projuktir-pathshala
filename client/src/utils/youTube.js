/* The id of a YouTube video, or null for another address:
   youtube.com/watch?v=ID, youtu.be/ID, youtube.com/shorts/ID, /embed/ID, /live/ID */
export function getYouTubeId(link) {
    const pattern =
        /^https?:\/\/(?:www\.|m\.)?(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|shorts\/|embed\/|live\/))([\w-]{11})/;
    return link?.match(pattern)?.[1] || null;
}

/* The address of the player for a link of YouTube, Vimeo or Google Drive, or null for a video file */
export function getPlayer(link, autoPlay = false) {
    const youTubeId = getYouTubeId(link);
    if (youTubeId) return `https://www.youtube-nocookie.com/embed/${youTubeId}?rel=0${autoPlay ? '&autoplay=1' : ''}`;

    const [, vimeoId, vimeoKey] =
        link?.match(/^https?:\/\/(?:www\.|player\.)?vimeo\.com\/(?:video\/)?(\d+)(?:\/(\w+))?/) ?? [];
    if (vimeoId) {
        const options = new URLSearchParams({ ...(vimeoKey && { h: vimeoKey }), ...(autoPlay && { autoplay: '1' }) });
        return `https://player.vimeo.com/video/${vimeoId}?${options}`;
    }

    const driveId = link?.match(/^https?:\/\/drive\.google\.com\/(?:file\/d\/|(?:open|uc)\?(?:.*&)?id=)([\w-]+)/)?.[1];
    return driveId ? `https://drive.google.com/file/d/${driveId}/preview` : null;
}
