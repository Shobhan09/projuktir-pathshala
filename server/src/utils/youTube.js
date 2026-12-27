/* The id of a YouTube video, or null for another address. client/src/utils/youTube.js has the same */
export function getYouTubeId(link) {
    const pattern =
        /^https?:\/\/(?:www\.|m\.)?(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:.*&)?v=|shorts\/|embed\/|live\/))([\w-]{11})/;
    return link?.match(pattern)?.[1] || null;
}

/* The picture YouTube has for the video */
export function getYouTubePhoto(link) {
    const id = getYouTubeId(link);
    return id && `https://i.ytimg.com/vi/${id}/hqdefault.jpg`;
}
