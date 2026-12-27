import { model, Schema } from '../database/index.js';
import { getYouTubeId } from '../utils/youTube.js';
import { file, order, required, twoLanguages } from './parts.js';

/* Success story of a student, with a video. It has a category, a course or both: without a category it is in
   the one of its course. utils/siteContent.js fills in what is left out */
const storySchema = new Schema({
    order,
    category: {
        type: String,
        required() {
            return !this.courseId;
        },
    },
    courseId: { type: Number, ref: 'Course' },
    title: required(twoLanguages),
    showOnHome: { type: Boolean, default: false }, // the admin chooses it for every video
    image: {
        ...file,
        required() {
            return !getYouTubeId(this.video); // YouTube has a picture of its own
        },
    },
    // A YouTube video or a file, not the page of a channel. Without it: the sample video of the storyText section
    video: {
        ...file,
        validate: (link) => !link || Boolean(getYouTubeId(link)) || /\.(mp4|webm)(\?.*)?$/i.test(link),
    },
});

export const Story = model('Story', storySchema);
