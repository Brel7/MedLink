import { cn } from '@/lib/utils';

// Motif de nœuds reliés, repris du bouclier MedLink. Purement décoratif.
const nodes: Array<[number, number]> = [
    [40, 60],
    [150, 30],
    [260, 90],
    [360, 40],
    [90, 170],
    [210, 200],
    [330, 170],
    [40, 290],
    [160, 310],
    [290, 280],
    [380, 330],
    [110, 410],
    [240, 400],
    [350, 440],
    [60, 520],
    [190, 510],
    [320, 540],
];

const links: Array<[number, number]> = [
    [0, 1],
    [1, 2],
    [2, 3],
    [0, 4],
    [1, 4],
    [4, 5],
    [2, 5],
    [5, 6],
    [3, 6],
    [4, 7],
    [7, 8],
    [5, 8],
    [8, 9],
    [6, 9],
    [9, 10],
    [7, 11],
    [8, 11],
    [11, 12],
    [9, 12],
    [12, 13],
    [10, 13],
    [11, 14],
    [14, 15],
    [12, 15],
    [15, 16],
    [13, 16],
];

export default function NetworkPattern({ className }: { className?: string }) {
    return (
        <svg
            aria-hidden="true"
            viewBox="0 0 420 580"
            preserveAspectRatio="xMidYMid slice"
            className={cn('pointer-events-none', className)}
        >
            <g stroke="currentColor" strokeWidth="1" opacity="0.5">
                {links.map(([a, b]) => (
                    <line
                        key={`${a}-${b}`}
                        x1={nodes[a][0]}
                        y1={nodes[a][1]}
                        x2={nodes[b][0]}
                        y2={nodes[b][1]}
                    />
                ))}
            </g>
            <g fill="currentColor">
                {nodes.map(([x, y], i) => (
                    <circle key={i} cx={x} cy={y} r={i % 3 === 0 ? 4 : 2.5} />
                ))}
            </g>
        </svg>
    );
}
