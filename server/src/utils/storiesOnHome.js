import { Story } from '../models/Story.js';

export const FIRST_ON_HOME = 8;

/* Once, for a database from before the switch "Show on home": the home page keeps the first ones, as it was */
export async function chooseStoriesForHome() {
    const stories = await Story.find().sort({ order: 1, _id: 1 }).lean();
    if (stories.some(({ showOnHome }) => typeof showOnHome === 'boolean')) return;

    await Story.bulkWrite(
        stories.map(({ _id }, index) => ({
            updateOne: { filter: { _id }, update: { $set: { showOnHome: index < FIRST_ON_HOME } } },
        }))
    );
}
