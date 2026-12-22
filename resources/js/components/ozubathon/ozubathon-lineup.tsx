import type { CSSProperties } from 'react';
import { cn } from '@/lib/utils';

const ASSETS = '/images/ozubathon/lineup';

export type Talent = {
    name: string;
    /** Its photo in public/images/ozubathon/lineup. */
    image: string;
    day: 1 | 2 | 3;
    date: string;
    time: string;
    /**
     * A group photo much wider than tall, as its height ÷ width: it stands at
     * the bottom with the label just above it, not over the faces.
     */
    wide?: number;
    /**
     * Name each person in the photo instead of the act: where their sticker
     * goes, as % of the slide (x: their centre, y: their chest).
     */
    people?: { name: string; x: number; y: number }[];
};

/** A slide's height ÷ width: the call to action's shape. */
const SLIDE_RATIO = 1223 / 960;

/** The Ozubathon 2026 rundown (brand/Talent OZUBATHON 2026/talent-rundown.txt). */
export const LINEUP: Talent[] = [
    {
        day: 1,
        date: 'Rabu, 23 Des',
        time: '14.30–15.15',
        name: 'Stand Here Alone x Aziz Harun',
        image: 'stand-here-alone-x-aziz-harun',
        wide: 0.5,
    },
    {
        day: 1,
        date: 'Rabu, 23 Des',
        time: '18.05–19.00',
        name: 'Nevel',
        image: 'nevel',
        wide: 0.718,
    },
    {
        day: 2,
        date: 'Kamis, 24 Des',
        time: '12.05–13.00',
        name: 'Ravi Andika',
        image: 'ravi-andika',
    },
    {
        day: 2,
        date: 'Kamis, 24 Des',
        time: '13.00–14.00',
        name: 'The Irjayanas',
        image: 'the-irjayanas',
        wide: 0.711,
    },
    {
        day: 2,
        date: 'Kamis, 24 Des',
        time: '14.00–15.00',
        name: 'Flower Haze',
        image: 'flower-haze',
    },
    {
        day: 2,
        date: 'Kamis, 24 Des',
        time: '22.00–23.00',
        name: 'Sir Dandy',
        image: 'sir-dandy',
    },
    {
        day: 3,
        date: 'Jumat, 25 Des',
        time: '10.05–11.00',
        name: 'Kopi Sanger',
        image: 'kopi-sanger',
        // Left to right. The photo stands in the lower 76%; neighbours
        // alternate heights so the long names don't collide.
        people: [
            { name: 'FLAVIOSHEVA', x: 27, y: 50 },
            { name: 'Uncle Yama', x: 43, y: 59 },
            { name: 'PARISGOINTOPARIS', x: 56, y: 50 },
            { name: 'JevonJevv', x: 74, y: 59 },
        ],
    },
    {
        day: 3,
        date: 'Jumat, 25 Des',
        time: '13.00–14.00',
        name: 'Dedap',
        image: 'dedap',
    },
    {
        day: 3,
        date: 'Jumat, 25 Des',
        time: '14.00–15.00',
        name: 'Sindikat Musik Pop',
        image: 'sindikat-musik-pop',
        wide: 0.611,
    },
    {
        day: 3,
        date: 'Jumat, 25 Des',
        time: '18.00–19.00',
        name: 'The Hollowcane',
        image: 'the-hollowcane-cropped',
        // Cropped at the thighs, so the label clears their faces.
        wide: 0.562,
    },
    {
        day: 3,
        date: 'Jumat, 25 Des',
        time: '19.00–20.00',
        name: 'Rimar',
        image: 'rimar',
    },
    {
        day: 3,
        date: 'Jumat, 25 Des',
        time: '20.00–21.00',
        name: 'Dimansyah Laitupa',
        image: 'dimansyah-laitupa',
    },
];

/**
 * One performer of the lineup: their cutout photo standing at the bottom of
 * the hero's slide, with the poster's stickers slapped over it (the day on
 * black tape, the name on a white-edged yellow sticker, date and time on a
 * white one), like the 55 Ozubathon lockup.
 *
 * `load` false renders the box without the photo, so slides not yet reached
 * don't download theirs. `active` plays the entrance: the photo pops up from
 * the performer's feet and the stickers slap on after it, each time the slide
 * comes round (the classes are added anew, which restarts the animations).
 */
export function TalentSlide({
    talent,
    load,
    active,
}: {
    talent: Talent;
    load: boolean;
    active: boolean;
}) {
    // Stickers slap on one after another once the photo has landed.
    const slap = active ? 'ozb-slap' : undefined;
    const delay = (ms: number) => ({ '--ozb-delay': `${ms}ms` }) as CSSProperties;

    return (
        // The call to action's shape, so every slide fills the same cell.
        <figure className="relative aspect-[960/1223] w-full">
            {load && (
                <img
                    src={`${ASSETS}/${talent.image}.webp`}
                    alt=""
                    decoding="async"
                    className={cn(
                        'absolute inset-x-0 bottom-0 size-full object-contain object-bottom drop-shadow-[0_10px_14px_rgba(0,0,0,0.28)]',
                        // Tall photos keep below the logo in the top-right corner.
                        !talent.wide && 'h-[76%]',
                        active && 'ozb-pop',
                    )}
                />
            )}
            {talent.people?.map((person, i) => (
                <span
                    key={person.name}
                    style={{
                        left: `${person.x}%`,
                        top: `${person.y}%`,
                        ...delay(420 + i * 90),
                    }}
                    className={cn(
                        slap,
                        'absolute -translate-x-1/2 border-[3px] border-oz-white bg-ozb-yellow px-2 py-1 font-ozb-display text-sm leading-none tracking-wide whitespace-nowrap text-oz-black shadow-[0_8px_16px_-6px_rgba(0,0,0,0.45)] sm:text-lg',
                        // A white tick up to the person it names.
                        "before:absolute before:-top-[10px] before:left-1/2 before:-translate-x-1/2 before:border-x-[7px] before:border-b-[7px] before:border-x-transparent before:border-b-oz-white before:content-['']",
                        i % 2 ? 'rotate-[2deg]' : '-rotate-[2deg]',
                    )}
                >
                    {person.name}
                </span>
            ))}
            <figcaption
                // A wide photo: resting on its top edge. A tall one: over the
                // lower body, clear of the meter in front on wide screens.
                style={
                    talent.wide
                        ? { bottom: `${(talent.wide / SLIDE_RATIO) * 100}%` }
                        : undefined
                }
                className={cn(
                    'absolute left-[3%] flex max-w-[94%] flex-col items-start font-ozb-display leading-none uppercase',
                    !talent.wide && 'bottom-[18%]',
                )}
            >
                <span
                    style={delay(300)}
                    className={cn(slap, 'relative z-10 ml-[4%] -rotate-[4deg] bg-oz-black px-3 py-1.5 text-lg tracking-wide text-oz-white shadow-[0_8px_16px_-6px_rgba(0,0,0,0.5)] sm:text-2xl')}
                >
                    Day {talent.day}
                </span>
                {/* Named person by person instead, on the photo. */}
                {talent.people ? (
                    <span className="sr-only">{talent.name}</span>
                ) : (
                    <span
                        style={delay(380)}
                        className={cn(slap, '-mt-1 -rotate-[2deg] border-[3px] border-oz-white bg-ozb-yellow px-3 py-1.5 text-3xl text-balance text-oz-black shadow-[0_8px_16px_-6px_rgba(0,0,0,0.45)] sm:text-4xl')}
                    >
                        {talent.name}
                    </span>
                )}
                <span
                    style={delay(460)}
                    className={cn(slap, 'mt-1.5 ml-[8%] rotate-[1.5deg] border-[3px] border-oz-black bg-oz-white px-2.5 py-1 text-base tracking-wide whitespace-nowrap text-oz-black shadow-[0_8px_16px_-6px_rgba(0,0,0,0.35)] sm:text-xl')}
                >
                    {talent.date} · {talent.time} WIB
                </span>
            </figcaption>
        </figure>
    );
}
