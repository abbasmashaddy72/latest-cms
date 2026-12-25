<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

/** Shared whitelist for public Vue backgrounds and admin previews; no arbitrary CSS is stored. */
final class BackgroundPresets
{
    public const STYLES = [
        'aurora' => [
            'label' => 'Aurora',
            'type' => 'gradient',
            'light' => 'radial-gradient(ellipse at 15% 15%,#bae6fd 0%,transparent 60%),radial-gradient(ellipse at 90% 70%,#f5d0fe 0%,transparent 65%)',
            'light_color' => '#f8fafc',
            'dark' => 'radial-gradient(ellipse at 15% 15%,#164e63 0%,transparent 60%),radial-gradient(ellipse at 90% 70%,#581c87 0%,transparent 65%)',
            'dark_color' => '#020617',
        ],
        'sunset' => [
            'label' => 'Sunset',
            'type' => 'gradient',
            'light' => 'linear-gradient(130deg,#fff7ed,#fed7aa 45%,#fbcfe8)',
            'dark' => 'linear-gradient(130deg,#1c1917,#7c2d12 50%,#4a044e)',
            'light_color' => '#f8fafc',
            'dark_color' => '#020617',
        ],
        'ocean' => [
            'label' => 'Ocean',
            'type' => 'gradient',
            'light' => 'linear-gradient(130deg,#e0f2fe,#bfdbfe 48%,#ccfbf1)',
            'dark' => 'linear-gradient(130deg,#020617,#082f49 48%,#134e4a)',
            'light_color' => '#f8fafc',
            'dark_color' => '#020617',
        ],
        'slate' => [
            'label' => 'Slate',
            'type' => 'gradient',
            'light' => 'linear-gradient(145deg,#f8fafc,#cbd5e1)',
            'dark' => 'linear-gradient(145deg,#020617,#1e293b)',
            'light_color' => '#f8fafc',
            'dark_color' => '#020617',
        ],
        'dots' => [
            'label' => 'Dot matrix',
            'type' => 'abstract',
            'light' => 'radial-gradient(circle,#94a3b8 1px,transparent 1.5px)',
            'light_color' => '#f8fafc',
            'dark' => 'radial-gradient(circle,#475569 1px,transparent 1.5px)',
            'dark_color' => '#020617',
            'size' => '24px 24px',
        ],
        'grid' => [
            'label' => 'Technical grid',
            'type' => 'abstract',
            'light' => 'linear-gradient(#94a3b844 1px,transparent 1px),linear-gradient(90deg,#94a3b844 1px,transparent 1px)',
            'light_color' => '#f8fafc',
            'dark' => 'linear-gradient(#38bdf833 1px,transparent 1px),linear-gradient(90deg,#38bdf833 1px,transparent 1px)',
            'dark_color' => '#030712',
            'size' => '32px 32px',
        ],
        'electric' => [
            'label' => 'Electric energy',
            'type' => 'abstract',
            'light' => 'radial-gradient(ellipse at 80% 20%,#7dd3fc 0%,transparent 42%),radial-gradient(ellipse at 12% 80%,#e9d5ff 0%,transparent 54%),repeating-linear-gradient(155deg,transparent 0 23px,#0284c722 24px 25px,transparent 26px 50px)',
            'light_color' => '#f8fafc',
            'dark' => 'radial-gradient(ellipse at 75% 18%,#1d4ed877 0%,transparent 48%),radial-gradient(ellipse at 18% 85%,#7e22ce88 0%,transparent 53%),repeating-linear-gradient(155deg,transparent 0 23px,#38bdf833 24px 25px,transparent 26px 50px)',
            'dark_color' => '#020617',
        ],
        'circuit' => [
            'label' => 'Circuit board',
            'type' => 'abstract',
            'light' => 'repeating-linear-gradient(90deg,transparent 0 47px,#0891b222 48px 49px,transparent 50px 96px),repeating-linear-gradient(0deg,transparent 0 47px,#0891b222 48px 49px,transparent 50px 96px),radial-gradient(circle at 70% 35%,#a5f3fc,transparent 60%)',
            'light_color' => '#f8fafc',
            'dark' => 'repeating-linear-gradient(90deg,transparent 0 47px,#22d3ee30 48px 49px,transparent 50px 96px),repeating-linear-gradient(0deg,transparent 0 47px,#22d3ee30 48px 49px,transparent 50px 96px),radial-gradient(circle at 70% 35%,#065f46,transparent 65%)',
            'dark_color' => '#020617',
        ],
        'mesh' => [
            'label' => 'Gradient mesh',
            'type' => 'abstract',
            'light' => 'radial-gradient(ellipse at 20% 25%,#f5d0fe 0%,transparent 55%),radial-gradient(ellipse at 80% 15%,#bfdbfe 0%,transparent 55%),radial-gradient(ellipse at 55% 90%,#99f6e4 0%,transparent 55%)',
            'light_color' => '#f8fafc',
            'dark' => 'radial-gradient(ellipse at 20% 25%,#701a75 0%,transparent 55%),radial-gradient(ellipse at 80% 15%,#1e40af 0%,transparent 55%),radial-gradient(ellipse at 55% 90%,#115e59 0%,transparent 55%)',
            'dark_color' => '#020617',
        ],
        'nebula' => [
            'label' => 'Nebula',
            'type' => 'abstract',
            'light' => 'radial-gradient(ellipse at 38% 40%,#c7d2fe,transparent 55%),radial-gradient(ellipse at 80% 60%,#f0abfc,transparent 55%)',
            'light_color' => '#f8fafc',
            'dark' => 'radial-gradient(ellipse at 38% 40%,#3730a3,transparent 60%),radial-gradient(ellipse at 80% 60%,#701a75,transparent 55%)',
            'dark_color' => '#020617',
        ],
        'wave' => [
            'label' => 'Neon waves',
            'type' => 'abstract',
            'light' => 'repeating-radial-gradient(ellipse at 15% 140%,transparent 0 18px,#8b5cf622 20px 22px,transparent 24px 35px),linear-gradient(125deg,#ede9fe,#e0f2fe)',
            'dark' => 'repeating-radial-gradient(ellipse at 15% 140%,transparent 0 18px,#a855f744 20px 22px,transparent 24px 35px),linear-gradient(125deg,#0f072c,#071b3a)',
            'light_color' => '#f8fafc',
            'dark_color' => '#020617',
        ],
        'topography' => [
            'label' => 'Topographic',
            'type' => 'abstract',
            'light' => 'repeating-radial-gradient(ellipse at 35% 70%,transparent 0 20px,#0f766e24 21px 22px,transparent 23px 37px)',
            'light_color' => '#f0fdfa',
            'dark' => 'repeating-radial-gradient(ellipse at 35% 70%,transparent 0 20px,#2dd4bf40 21px 22px,transparent 23px 37px)',
            'dark_color' => '#022c22',
        ],
        'crimson_pulse' => [
            'label' => 'Crimson Pulse',
            'type' => 'gradient',
            'light' => 'radial-gradient(ellipse at 18% 18%,#fecdd3 0%,transparent 52%),radial-gradient(ellipse at 85% 78%,#dbeafe 0%,transparent 58%)',
            'light_color' => '#f8fafc',
            'dark' => 'radial-gradient(ellipse at 18% 18%,#88133766 0%,transparent 55%),radial-gradient(ellipse at 85% 78%,#1e3a8a88 0%,transparent 60%)',
            'dark_color' => '#020617',
        ],
        'emerald_mist' => [
            'label' => 'Emerald Mist',
            'type' => 'gradient',
            'light' => 'linear-gradient(135deg,#ecfdf5,#d1fae5 48%,#e0f2fe)',
            'light_color' => '#f8fafc',
            'dark' => 'linear-gradient(135deg,#022c22,#064e3b 50%,#0f172a)',
            'dark_color' => '#020617',
        ],
        'royal_velvet' => [
            'label' => 'Royal Velvet',
            'type' => 'gradient',
            'light' => 'linear-gradient(135deg,#eef2ff,#e0e7ff 45%,#fae8ff)',
            'light_color' => '#f8fafc',
            'dark' => 'linear-gradient(135deg,#0f172a,#312e81 50%,#4c1d95)',
            'dark_color' => '#020617',
        ],
        'diagonal_waves' => [
            'label' => 'Diagonal Waves',
            'type' => 'abstract',
            'light' => 'repeating-linear-gradient(135deg,transparent 0 28px,#4f46e514 28px 30px,transparent 30px 58px),radial-gradient(circle at 80% 15%,#e0e7ff,transparent 55%)',
            'light_color' => '#f8fafc',
            'dark' => 'repeating-linear-gradient(135deg,transparent 0 28px,#818cf822 28px 30px,transparent 30px 58px),radial-gradient(circle at 80% 15%,#1e1b4b,transparent 60%)',
            'dark_color' => '#020617',
        ],
        'concentric_rings' => [
            'label' => 'Concentric Rings',
            'type' => 'abstract',
            'light' => 'repeating-radial-gradient(circle at 50% 0%,transparent 0 36px,#0284c714 37px 38px,transparent 39px 76px)',
            'light_color' => '#f8fafc',
            'dark' => 'repeating-radial-gradient(circle at 50% 0%,transparent 0 36px,#38bdf824 37px 38px,transparent 39px 76px)',
            'dark_color' => '#020617',
        ],
        'spotlight' => [
            'label' => 'Top Spotlight',
            'type' => 'abstract',
            'light' => 'radial-gradient(ellipse 80% 50% at 50% -10%,#bfdbfe 0%,transparent 70%)',
            'light_color' => '#ffffff',
            'dark' => 'radial-gradient(ellipse 80% 50% at 50% -10%,#1d4ed855 0%,transparent 70%)',
            'dark_color' => '#020617',
        ],
        'indigo_fuchsia' => [
            'label' => 'Indigo Fuchsia',
            'type' => 'gradient',
            'light' => 'linear-gradient(135deg,#eef2ff,#e0e7ff 45%,#fae8ff)',
            'light_color' => '#f8fafc',
            'dark' => 'linear-gradient(135deg,#1e1b4b,#312e81 48%,#701a75)',
            'dark_color' => '#020617',
        ],
        'warm_amber' => [
            'label' => 'Warm Amber',
            'type' => 'gradient',
            'light' => 'linear-gradient(135deg,#fffbeb,#fef3c7 50%,#ffedd5)',
            'light_color' => '#fafaf9',
            'dark' => 'linear-gradient(135deg,#1c1917,#451a03 52%,#292524)',
            'dark_color' => '#0c0a09',
        ],
        'teal_horizon' => [
            'label' => 'Teal Horizon',
            'type' => 'gradient',
            'light' => 'linear-gradient(135deg,#f0fdfa,#ccfbf1 48%,#e0f2fe)',
            'light_color' => '#f8fafc',
            'dark' => 'linear-gradient(135deg,#042f2e,#115e59 48%,#0c4a6e)',
            'dark_color' => '#020617',
        ],
        'cyber_glow' => [
            'label' => 'Cyber Glow',
            'type' => 'abstract',
            'light' => 'radial-gradient(ellipse at 20% 20%,#cffafe 0%,transparent 48%),radial-gradient(ellipse at 85% 80%,#e0e7ff 0%,transparent 52%),linear-gradient(#0284c710 1px,transparent 1px),linear-gradient(90deg,#0284c710 1px,transparent 1px)',
            'light_color' => '#f8fafc',
            'dark' => 'radial-gradient(ellipse at 20% 20%,#0e749055 0%,transparent 50%),radial-gradient(ellipse at 85% 80%,#3730a366 0%,transparent 55%),linear-gradient(#38bdf818 1px,transparent 1px),linear-gradient(90deg,#38bdf818 1px,transparent 1px)',
            'dark_color' => '#020617',
            'size' => '36px 36px',
        ],
        'soft_mesh_grid' => [
            'label' => 'Architectural Grid',
            'type' => 'abstract',
            'light' => 'linear-gradient(#64748b18 1px,transparent 1px),linear-gradient(90deg,#64748b18 1px,transparent 1px)',
            'light_color' => '#ffffff',
            'dark' => 'linear-gradient(#94a3b81a 1px,transparent 1px),linear-gradient(90deg,#94a3b81a 1px,transparent 1px)',
            'dark_color' => '#020617',
            'size' => '40px 40px',
        ],
        'prism_aurora' => [
            'label' => 'Prism Aurora',
            'type' => 'abstract',
            'light' => 'radial-gradient(ellipse at 12% 20%,#dbeafe 0%,transparent 50%),radial-gradient(ellipse at 88% 25%,#fce7f3 0%,transparent 48%),radial-gradient(ellipse at 50% 85%,#ccfbf1 0%,transparent 55%)',
            'light_color' => '#ffffff',
            'dark' => 'radial-gradient(ellipse at 12% 20%,#1e3a8a66 0%,transparent 52%),radial-gradient(ellipse at 88% 25%,#83184366 0%,transparent 50%),radial-gradient(ellipse at 50% 85%,#134e4a66 0%,transparent 55%)',
            'dark_color' => '#020617',
        ],
    ];

    public static function style(?string $name): array
    {
        $aliases = [
            'aura' => 'aurora',
            'essence' => 'wave',
            'fusion' => 'mesh',
            'harmony' => 'ocean',
            'metaphor' => 'topography',
            'nexus' => 'circuit',
            'paradigm' => 'grid',
            'spectrum' => 'electric',
            'synthesis' => 'nebula',
        ];
        $name ??= 'aurora';
        $key = $aliases[$name] ?? $name;

        return self::STYLES[$key] ?? self::STYLES['aurora'];
    }
}
