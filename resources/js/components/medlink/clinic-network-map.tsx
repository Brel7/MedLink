import { cn } from '@/lib/utils';

// Les trois cliniques placées selon leurs coordonnées réelles (nord en haut),
// reliées au bouclier MedLink : le réseau du logo devient la carte du réseau de soins.
type Clinic = {
    city: string;
    lat: number;
    lon: number;
    labelSide: 'start' | 'end';
};

const clinics: Clinic[] = [
    { city: 'Tunis', lat: 36.8065, lon: 10.1815, labelSide: 'start' },
    { city: 'Sousse', lat: 35.8256, lon: 10.6084, labelSide: 'end' },
    { city: 'Sfax', lat: 34.7406, lon: 10.7603, labelSide: 'end' },
];

const view = { width: 360, height: 420 };
const bounds = { north: 37.2, south: 34.35, west: 9.55, east: 11.35 };

function project(lat: number, lon: number): [number, number] {
    const x = ((lon - bounds.west) / (bounds.east - bounds.west)) * view.width;
    const y =
        ((bounds.north - lat) / (bounds.north - bounds.south)) * view.height;

    return [Math.round(x), Math.round(y)];
}

const hub: [number, number] = [96, 236];

export default function ClinicNetworkMap({
    className,
}: {
    className?: string;
}) {
    const points = clinics.map((c) => ({ ...c, at: project(c.lat, c.lon) }));

    return (
        <figure className={cn('relative', className)}>
            <svg
                viewBox={`0 0 ${view.width} ${view.height}`}
                role="img"
                aria-labelledby="clinic-map-title"
                className="h-auto w-full overflow-visible"
            >
                <title id="clinic-map-title">
                    Le réseau MedLink relie les cliniques de Tunis, Sousse et
                    Sfax
                </title>

                <g
                    className="text-accent-cyan"
                    stroke="currentColor"
                    fill="none"
                >
                    {points.map((p) => (
                        <line
                            key={`hub-${p.city}`}
                            x1={hub[0]}
                            y1={hub[1]}
                            x2={p.at[0]}
                            y2={p.at[1]}
                            strokeWidth="1.5"
                            strokeDasharray="4 6"
                            className="network-draw"
                        />
                    ))}
                    <polyline
                        points={points.map((p) => p.at.join(',')).join(' ')}
                        strokeWidth="2.5"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        strokeDasharray="400"
                        className="network-draw text-primary"
                        stroke="currentColor"
                    />
                </g>

                {points.map((p) => (
                    <g
                        key={p.city}
                        transform={`translate(${p.at[0]} ${p.at[1]})`}
                    >
                        <circle r="15" className="fill-accent-cyan/25" />
                        <circle r="7" className="fill-primary" />
                        <circle r="2.5" className="fill-white" />
                        <text
                            x={p.labelSide === 'end' ? 22 : -22}
                            y="6"
                            textAnchor={p.labelSide === 'end' ? 'start' : 'end'}
                            className="fill-foreground font-display text-[17px] font-semibold"
                        >
                            {p.city}
                        </text>
                    </g>
                ))}

                <image
                    href="/images/medlink-shield.png"
                    x={hub[0] - 50}
                    y={hub[1] - 56}
                    width="100"
                    height="112"
                />
            </svg>
        </figure>
    );
}
