import { pauseOtherVideos } from '../../utils/pauseOtherVideos';
import { getPlayer } from '../../utils/youTube';
import './Video.css';

/* A video file (/uploads/… or https://….mp4) or a link of YouTube, Vimeo or Google Drive.

   poster    the photo before it starts. The others show their own
   title     for screen readers
   autoPlay  starts at once, after a click of the visitor (optional) */
export default function Video({ video, poster, title, autoPlay = false }) {
    const player = getPlayer(video, autoPlay);

    if (player) {
        return (
            <iframe
                className="video"
                src={player}
                title={title}
                allow="autoplay; encrypted-media; picture-in-picture"
                allowFullScreen
                loading="lazy"
            ></iframe>
        );
    }

    return (
        <video
            className="video"
            src={video}
            poster={poster}
            controls
            autoPlay={autoPlay}
            playsInline
            preload="none"
            onPlay={(event) => pauseOtherVideos(event.target)}
        ></video>
    );
}
