<?php

namespace App\Support;

/**
 * The mangrove genera users pick when mapping, with the local name and a short plain description,
 * so residents and experts read the dashboard's genus figures the same way.
 */
class MangroveGenera
{
    /**
     * `image` is a sample photo under public/ (Wikimedia Commons; `credit` + `source` give the attribution
     * its licence asks for).
     *
     * `species` lists the Philippine species of the genus. Each has a tree photo (`image` + `note`) and, when there is
     * a photo, `leaves` and `roots` ({note, image, credit, source}); the genus `roots` is shown for species without
     * their own. Photos are Wikimedia Commons (own `credit` + `source`) under public/images/genera/species/ (240 px
     * copies in thumbs/), or, where Commons had none, the field guide's (SPECIES_CREDIT).
     *
     * `more`: listed behind "More genera" in the pickers (the main seven are always shown). Genera and local names
     * follow J. H. Primavera's Field Guide to Philippine Mangroves; a genus photo from the guide has no `source`.
     *
     * @var array<string, array{local: string, about: string, color: string, image: string, credit: string, source: string, species: list<array{name: string, local: string, note: string, image: string, credit?: string, source?: string, leaves?: array<string, string>, roots?: array<string, string>}>, roots?: array<string, string>}>
     */
    public const INFO = [
        'Rhizophora' => [
            'local' => 'Bakawan',
            'about' => 'Stilt roots that arch out from the trunk. The most common mangrove for planting.',
            'color' => '#1e9e62',
            'image' => 'images/genera/rhizophora.jpg',
            'credit' => 'Photo: Tauʻolunga, CC BY-SA 3.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Rhizophora_mangle.jpg',
            'roots' => ['note' => 'Stilt roots arch out from the trunk and low branches into the mud.', 'image' => 'images/genera/species/rhizophora-apiculata-roots.jpg', 'credit' => 'Photo: Foo Chuan Wei, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Rhizophora_apiculata_-_Brunei_-_511451148.jpg'],
            'species' => [
                [
                    'name' => 'Rhizophora apiculata', 'local' => 'bakhaw lalaki',
                    'note' => 'Tall tree in dense stands, along creeks and the middle of the forest.',
                    'image' => 'images/genera/species/rhizophora-apiculata-tree.jpg', 'credit' => 'Photo: Bernard DUPONT from FRANCE, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Tall-stilt_Mangroves_(Rhizophora_apiculata)_(15851577945).jpg',
                    'leaves' => ['note' => 'Leaves end in a sharp point; leaf stalks and midribs are often reddish.', 'image' => 'images/genera/species/rhizophora-apiculata-leaves.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Rhizophora_apiculata_Blume_(53231938109).jpg'],
                    'roots' => ['image' => 'images/genera/species/rhizophora-apiculata-roots.jpg', 'credit' => 'Photo: Foo Chuan Wei, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Rhizophora_apiculata_-_Brunei_-_511451148.jpg'],
                ],
                [
                    'name' => 'Rhizophora mucronata', 'local' => 'bakhaw babae',
                    'note' => 'Large tree on soft, deep mud; the longest, warty seedlings.',
                    'image' => 'images/genera/species/rhizophora-mucronata-tree.jpg', 'credit' => 'Photo: Bernard DUPONT from FRANCE, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Tall-stilted_Mangrove_(Rhizophora_mucronata)_(9734173658).jpg',
                    'leaves' => ['note' => 'Broad leaves ending in a long, thin spiny tip.', 'image' => 'images/genera/species/rhizophora-mucronata-leaves.jpg', 'credit' => 'Photo: CC0 (public domain)', 'source' => 'https://commons.wikimedia.org/wiki/File:Indo-West_Pacific_Stilt_Mangrove_imported_from_iNaturalist_photo_256753741_on_27_February_2024.jpg'],
                    'roots' => ['image' => 'images/genera/species/rhizophora-mucronata-roots.jpg', 'credit' => 'Photo: CC0 (public domain)', 'source' => 'https://commons.wikimedia.org/wiki/File:Indo-West_Pacific_Stilt_Mangrove_imported_from_iNaturalist_photo_256753680_on_27_February_2024.jpg'],
                ],
                [
                    'name' => 'Rhizophora stylosa', 'local' => 'bakhaw bato',
                    'note' => 'Small to medium tree, often on sandy or rocky shores.',
                    'image' => 'images/genera/species/rhizophora-stylosa-tree.jpg', 'credit' => 'Photo: Jennifer M. Real, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Rhizopora_stylosa_at_Bongalonan_Marine_Sanctuary.jpg',
                    'leaves' => ['note' => 'Leaves with a short spiny tip; flowers have a long style.', 'image' => 'images/genera/species/rhizophora-stylosa-leaves.jpg', 'credit' => 'Photo: John Robert McPherson, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Rhizophora_stylosa,_Nudgee_Creek,_Nudgee_Beach_IMGP0920.jpg'],
                    'roots' => ['image' => 'images/genera/species/rhizophora-stylosa-roots.jpg', 'credit' => 'Photo: Jonathan Wilkins, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Detail_of_mangrove_roots.jpg'],
                ],
            ],
        ],
        'Avicennia' => [
            'local' => 'Bungalon',
            'about' => 'Pencil-like roots poking up from the mud around the tree. Often on the edges of a stand.',
            'color' => '#2b8fb8',
            'image' => 'images/genera/avicennia.jpg',
            'credit' => 'Photo: public domain',
            'source' => 'https://commons.wikimedia.org/wiki/File:Avicennia_germinans.jpg',
            'roots' => ['note' => 'Pencil-like breathing roots (pneumatophores) poke up from the mud around the tree.', 'image' => 'images/genera/species/avicennia-marina-roots.jpg', 'credit' => 'Photo: Peripitus, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Pneumatophore_overkill_-_grey_mangrove.JPG'],
            'species' => [
                [
                    'name' => 'Avicennia alba', 'local' => 'bungalon, apiapi, miapi',
                    'note' => 'Spreading tree at the seaward edge, on soft mud.',
                    'image' => 'images/genera/species/avicennia-alba-tree.jpg', 'credit' => 'Photo: Wie146, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Avic_alba_20210420-105242_ppk.jpg',
                    'leaves' => ['note' => 'Narrow, pointed leaves, silvery-white underneath; small orange flowers.', 'image' => 'images/genera/species/avicennia-alba-leaves.jpg', 'credit' => 'Photo: Wie146, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Avic_alba_20210420-114257_ppk.jpg'],
                ],
                [
                    'name' => 'Avicennia marina', 'local' => 'bungalon, apiapi, miapi',
                    'note' => 'Shrub or tree with smooth, pale grey bark that flakes in patches.',
                    'image' => 'images/genera/species/avicennia-marina-tree.jpg', 'credit' => 'Photo: Colin Trainor, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Mature_mangrove_tree_(Avicennia_marina)_at_edge_of_Lake_Be_Malae.jpg',
                    'leaves' => ['note' => 'Leaves are greyish-white underneath.', 'image' => 'images/genera/species/avicennia-marina-leaves.jpg', 'credit' => 'Photo: Peripitus, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Grey_Mangrove_leaf_underside.jpg'],
                    'roots' => ['image' => 'images/genera/species/avicennia-marina-roots.jpg', 'credit' => 'Photo: Peripitus, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Pneumatophore_overkill_-_grey_mangrove.JPG'],
                ],
                [
                    'name' => 'Avicennia officinalis', 'local' => 'bungalon, apiapi, miapi',
                    'note' => 'Tree with a dense crown, more on the landward side.',
                    'image' => 'images/genera/species/avicennia-officinalis-tree.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Avicennia_officinalis_(2445950610).jpg',
                    'leaves' => ['note' => 'Broad leaves, rounded at the tip; larger yellow-orange flowers.', 'image' => 'images/genera/species/avicennia-officinalis-leaves.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Avicennia_officinalis_(2682502984).jpg'],
                ],
                [
                    'name' => 'Avicennia rumphiana', 'local' => 'bungalon, apiapi, miapi',
                    'note' => 'Hairy, brownish leaf undersurface and hairy fruit.',
                    'image' => 'images/genera/species/avicennia-rumphiana.jpg',
                ],
            ],
        ],
        'Sonneratia' => [
            'local' => 'Pagatpat',
            'about' => 'Cone-shaped breathing roots and large fluffy flowers. Usually on the seaward side.',
            'color' => '#c07818',
            'image' => 'images/genera/sonneratia.jpg',
            'credit' => 'Photo: Ton Rulkens, CC BY-SA 2.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Sonneratia_alba_-_fruit_(8349980264).jpg',
            'roots' => ['note' => 'Thick, cone-shaped breathing roots, taller and sturdier than Avicennia\'s.', 'image' => 'images/genera/species/sonneratia-alba-roots.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Sonneratia_alba_Sm._(52264549541).jpg'],
            'species' => [
                [
                    'name' => 'Sonneratia alba', 'local' => 'pagatpat',
                    'note' => 'Tree on the seaward edge, in the open sea front.',
                    'image' => 'images/genera/species/sonneratia-alba-tree.jpg', 'credit' => 'Photo: Ariefrahman, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Sonneratia_alba_-_Manado_(1).JPG',
                    'leaves' => ['note' => 'Thick, rounded leaves; the fruit sits in a star-shaped cup.', 'image' => 'images/genera/species/sonneratia-alba-leaves.jpg', 'credit' => 'Photo: Ton Rulkens from Mozambique, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Sonneratia_alba_-_fruit_(8349980264).jpg'],
                    'roots' => ['image' => 'images/genera/species/sonneratia-alba-roots.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Sonneratia_alba_Sm._(52264549541).jpg'],
                ],
                [
                    'name' => 'Sonneratia caseolaris', 'local' => 'pedada',
                    'note' => 'Tree along rivers and brackish water, with drooping branches.',
                    'image' => 'images/genera/species/sonneratia-caseolaris-tree.jpg', 'credit' => 'Photo: Judgefloro, Public domain', 'source' => 'https://commons.wikimedia.org/wiki/File:08734JfMasantolSanIsidroAnacfvf_08.JPG',
                    'leaves' => ['note' => 'Narrower, pointed leaves; flowers with pink-red stamens.', 'image' => 'images/genera/species/sonneratia-caseolaris-leaves.jpg', 'credit' => 'Photo: Renjusplace, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Sonneratia_caseolaris,_Apple_Mangrove._%E0%B4%86%E0%B4%AA%E0%B5%8D%E0%B4%AA%E0%B4%BF%E0%B5%BE_%E0%B4%95%E0%B4%A3%E0%B5%8D%E0%B4%9F%E0%B5%BD_flower.jpg'],
                    'roots' => ['image' => 'images/genera/species/sonneratia-caseolaris-roots.jpg', 'credit' => 'Photo: Shagil Kannur, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Mangroves_at_Muzhappilangad,_Kannur,_Kerala_00_(27).jpg'],
                ],
                [
                    'name' => 'Sonneratia ovata', 'local' => 'pedada',
                    'note' => 'Small tree of less salty, inner areas, with very round, broad leaves.',
                    'image' => 'images/genera/species/sonneratia-ovata-tree.jpg', 'credit' => 'Photo: Abu Hamas, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Sonneratia_ovata.jpg',
                ],
            ],
        ],
        'Bruguiera' => [
            'local' => 'Pototan',
            'about' => 'Knee-shaped roots. Grows a little further inland, behind the stilt-root trees.',
            'color' => '#8e5bb5',
            'image' => 'images/genera/bruguiera.jpg',
            'credit' => 'Photo: Ton Rulkens, CC BY-SA 2.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera_gymnorrhiza_-_flowers_and_fruit_(8349980084).jpg',
            'roots' => ['note' => 'Knee roots loop up out of the mud; the trunk base has small buttresses.', 'image' => 'images/genera/species/bruguiera-gymnorrhiza-roots.jpg', 'credit' => 'Photo: Anonymous Powered, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera_gymnorhiza_roots.jpg'],
            'species' => [
                [
                    'name' => 'Bruguiera cylindrica', 'local' => 'pototan, busain',
                    'note' => 'Small to medium tree, often in stands on firm mud.',
                    'image' => 'images/genera/species/bruguiera-cylindrica-tree.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera_cylindrica_(L.)_Blume_(48149770441).jpg',
                    'leaves' => ['note' => 'Pointed, glossy leaves; small greenish-white flowers.', 'image' => 'images/genera/species/bruguiera-cylindrica-leaves.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera_cylindrica_(L.)_Blume_(53232091300).jpg'],
                ],
                [
                    'name' => 'Bruguiera gymnorrhiza', 'local' => 'pototan, busain',
                    'note' => 'Large tree with a dense, dark crown.',
                    'image' => 'images/genera/species/bruguiera-gymnorrhiza-tree.jpg', 'credit' => 'Photo: John Robert McPherson, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera_gymnorrhiza,_between_dune_and_Avicennia_marina_shrubland,_Nudgee_Creek_01.jpg',
                    'leaves' => ['note' => 'Large leathery leaves; big red flowers.', 'image' => 'images/genera/species/bruguiera-gymnorrhiza-leaves.jpg', 'credit' => 'Photo: MaedaAkihiko, CC0', 'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera-gymnorhiza_Flower.jpg'],
                    'roots' => ['image' => 'images/genera/species/bruguiera-gymnorrhiza-roots.jpg', 'credit' => 'Photo: Anonymous Powered, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera_gymnorhiza_roots.jpg'],
                ],
                [
                    'name' => 'Bruguiera parviflora', 'local' => 'langarai',
                    'note' => 'Slender tree with a narrow crown.',
                    'image' => 'images/genera/species/bruguiera-parviflora-tree.jpg', 'credit' => 'Photo: Wibowo Djatmiko (Wie146), CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Brugu_parvi_111021-18703_H_kbu.jpg',
                    'leaves' => ['note' => 'Yellowish-green leaves, tiny flowers and long, very thin seedlings.', 'image' => 'images/genera/species/bruguiera-parviflora-leaves.jpg', 'credit' => 'Photo: Wibowo Djatmiko (Wie146), CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Brugu_parvi_111021-18857_Fr_kbu.jpg'],
                    'roots' => ['image' => 'images/genera/species/bruguiera-parviflora-roots.jpg', 'credit' => 'Photo: Wibowo Djatmiko (Wie146), CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Brugu_parvi_111020-18576_R_kbu.jpg'],
                ],
                [
                    'name' => 'Bruguiera sexangula', 'local' => 'pototan',
                    'note' => 'Medium tree, often along creeks.',
                    'image' => 'images/genera/species/bruguiera-sexangula-tree.jpg', 'credit' => 'Photo: Krzysztof Ziarnek, Kenraiz, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera_sexangula_kz05.jpg',
                    'leaves' => ['note' => 'Glossy leaves; yellow to orange flowers.', 'image' => 'images/genera/species/bruguiera-sexangula-leaves.jpg', 'credit' => 'Photo: Krzysztof Ziarnek, Kenraiz, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Bruguiera_sexangula_kz01.jpg'],
                ],
            ],
        ],
        'Ceriops' => [
            'local' => 'Tungog',
            'about' => 'Small trees or shrubs with short knee roots, on higher, drier ground.',
            'color' => '#d04030',
            'image' => 'images/genera/ceriops.jpg',
            'credit' => 'Photo: Ton Rulkens, CC BY-SA 2.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Ceriops_tagal_-_flowers_(8349980250).jpg',
            'roots' => ['note' => 'Small buttresses at the trunk base and short knee roots.'],
            'species' => [
                [
                    'name' => 'Ceriops decandra', 'local' => 'baras-baras',
                    'note' => 'Bushy shrub or small tree with rounded leaves; short seedlings.',
                    'image' => 'images/genera/species/ceriops-decandra.jpg',
                ],
                [
                    'name' => 'Ceriops tagal', 'local' => 'tungog, tangal',
                    'note' => 'Small tree, often in dense thickets on higher ground.',
                    'image' => 'images/genera/species/ceriops-tagal-tree.jpg', 'credit' => 'Photo: Abu Hamas, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Ceriops_tagal_50590387.jpg',
                    'leaves' => ['note' => 'Rounded leaves clustered at the branch tips; long, ridged seedlings.', 'image' => 'images/genera/species/ceriops-tagal-leaves.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Ceriops_tagal_(Perr.)_C.B.Rob._(48149859877).jpg'],
                ],
            ],
        ],
        'Xylocarpus' => [
            'local' => 'Tabigi',
            'about' => 'Large round fruits like cannonballs and flat, snaking roots. On the landward side.',
            'color' => '#6b7d2a',
            'image' => 'images/genera/xylocarpus.jpg',
            'credit' => 'Photo: Toby Hudson, CC BY-SA 3.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Xylocarpus_granatum.jpg',
            'roots' => ['note' => 'Roots spread over the ground from the trunk base.'],
            'species' => [
                [
                    'name' => 'Xylocarpus granatum', 'local' => 'tabigi',
                    'note' => 'Tree with smooth, peeling bark and big round fruits.',
                    'image' => 'images/genera/species/xylocarpus-granatum-tree.jpg', 'credit' => 'Photo: juggadery, CC BY 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Dhundul_tree_(23617916672).jpg',
                    'leaves' => ['note' => 'Compound leaves of 2–3 pairs of rounded leaflets.', 'image' => 'images/genera/species/xylocarpus-granatum-leaves.jpg', 'credit' => 'Photo: Tony van Kampen, CC BY 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Xylocarpus_granatum_195278393.jpg'],
                    'roots' => ['note' => 'Flat, snake-like plank roots wind across the ground.'],
                ],
                [
                    'name' => 'Xylocarpus moluccensis', 'local' => 'piag-ao',
                    'note' => 'Tree with rough, fissured bark; leaves turn red before falling.',
                    'image' => 'images/genera/species/xylocarpus-moluccensis-tree.jpg', 'credit' => 'Photo: Steve Fitzgerald, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Xylocarpus-moluccensis-SF24190-01.jpg',
                    'leaves' => ['note' => 'Compound leaves with pointed leaflets.', 'image' => 'images/genera/species/xylocarpus-moluccensis-leaves.jpg', 'credit' => 'Photo: Steve Fitzgerald, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Xylocarpus-moluccensis-SF23319-01.jpg'],
                    'roots' => ['note' => 'Cone-shaped breathing roots around the tree.'],
                ],
            ],
        ],
        'Nypa' => [
            'local' => 'Nipa/Sasa',
            'about' => 'A palm without a trunk along rivers and creeks. Its leaves are used for roofing.',
            'color' => '#e6a23c',
            'image' => 'images/genera/nypa.jpg',
            'credit' => 'Photo: Qaalvin, CC BY-SA 3.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Nipa_palms.jpg',
            'roots' => ['note' => 'No trunk: a thick stem creeps under the mud and the leaves rise straight from it.'],
            'species' => [
                [
                    'name' => 'Nypa fruticans', 'local' => 'nipa, sasa',
                    'note' => 'Trunkless palm in clumps along rivers and creeks.',
                    'image' => 'images/genera/species/nypa-fruticans-tree.jpg', 'credit' => 'Photo: luluchouette, CC BY 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Nypa_fruticans_258785735.jpg',
                    'leaves' => ['note' => 'Long, feather-like fronds rising from the ground; a ball-shaped fruit cluster.', 'image' => 'images/genera/species/nypa-fruticans-leaves.jpg', 'credit' => 'Photo: luluchouette, CC BY 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Nypa_fruticans_282440316.jpg'],
                    'roots' => ['image' => 'images/genera/species/nypa-fruticans-roots.jpg', 'credit' => 'Photo: Tim Hirsch, CC BY 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Nypa_fruticans_244938790.jpg'],
                ],
            ],
        ],
        'Acanthus' => [
            'local' => 'Lagiwliw',
            'about' => 'A low, spiny shrub (sea holly) with holly-like leaves and spikes of flowers, on muddy banks under taller mangroves.',
            'color' => '#7c5cbf',
            'more' => true,
            'image' => 'images/genera/acanthus.jpg',
            'credit' => 'Photo: Vengolis, CC BY-SA 4.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Acanthus_ilicifolius_09382.JPG',
            'species' => [
                [
                    'name' => 'Acanthus ebracteatus', 'local' => 'lagiwliw, ragoyroy',
                    'note' => 'Spiny, holly-like leaves and white flowers.',
                    'image' => 'images/genera/species/acanthus-ebracteatus-tree.jpg', 'credit' => 'Photo: Renjusplace, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Sea_holly,_Holly_Mangrove_(Acanthus_ebracteatus).jpeg',
                    'leaves' => ['note' => 'White flowers on a spike above the spiny leaves.', 'image' => 'images/genera/species/acanthus-ebracteatus-leaves.jpg', 'credit' => 'Photo: Raffi Kojian, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Acanthus_ebracteatus.jpg'],
                ],
                [
                    'name' => 'Acanthus ilicifolius', 'local' => 'lagiwliw, ragoyroy',
                    'note' => 'Spiny shrub with pale blue to purple flowers.',
                    'image' => 'images/genera/species/acanthus-ilicifolius-tree.jpg', 'credit' => 'Photo: Vengolis, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Acanthus_ilicifolius_09392.jpg',
                    'leaves' => ['note' => 'Holly-like leaves with sharp spines along the edge.', 'image' => 'images/genera/species/acanthus-ilicifolius-leaves.jpg', 'credit' => 'Photo: Krzysztof Ziarnek, Kenraiz, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Acanthus_ilicifolius_kz01.jpg'],
                ],
                [
                    'name' => 'Acanthus volubilis', 'local' => 'lagiwliw, ragoyroy',
                    'note' => 'A twining shrub with white flowers; its leaves have no spines.',
                    'image' => 'images/genera/species/acanthus-volubilis-tree.jpg',
                    'leaves' => ['note' => 'Smooth-edged leaf, without the spines of the other two.', 'image' => 'images/genera/species/acanthus-volubilis-leaves.jpg'],
                ],
            ],
        ],
        'Acrostichum' => [
            'local' => 'Palaypay',
            'about' => 'A large fern (mangrove fern), not a tree. Grows in thick clumps on higher, firmer ground and in clearings.',
            'color' => '#4f9d2d',
            'more' => true,
            'image' => 'images/genera/acrostichum.jpg',
            'credit' => 'Photo: Hans Hillewaert, CC BY-SA 3.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Acrostichum_aureum_(Rio_Suarez).jpg',
            'species' => [
                [
                    'name' => 'Acrostichum aureum', 'local' => 'palaypay',
                    'note' => 'Tall fern whose frond tips are blunt.',
                    'image' => 'images/genera/species/acrostichum-aureum-tree.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Acrostichum_aureum_(5506832086).jpg',
                    'leaves' => ['note' => 'Leathery fronds; the fertile tips turn rusty brown with spores.', 'image' => 'images/genera/species/acrostichum-aureum-leaves.jpg', 'credit' => 'Photo: Vengolis, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Golden_Leather_Fern.jpg'],
                ],
                [
                    'name' => 'Acrostichum speciosum', 'local' => 'palaypay',
                    'note' => 'Smaller fern whose frond tips are long and pointed.',
                    'image' => 'images/genera/species/acrostichum-speciosum-tree.jpg', 'credit' => 'Photo: Steve Fitzgerald, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Acrostichum-speciosum-SF25245-01.jpg',
                    'leaves' => ['note' => 'Narrow fronds ending in a pointed tip.', 'image' => 'images/genera/species/acrostichum-speciosum-leaves.jpg', 'credit' => 'Photo: Steve Fitzgerald, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Acrostichum-speciosum-SF22217-02.jpg'],
                ],
            ],
        ],
        'Aegiceras' => [
            'local' => 'Saging-saging',
            'about' => 'A shrub or small tree with rounded leaves and fruits shaped like tiny bananas or horns.',
            'color' => '#d1497a',
            'more' => true,
            'image' => 'images/genera/aegiceras.jpg',
            'credit' => 'Photo: Vengolis, CC BY-SA 4.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Aegiceras_corniculatum_07666.JPG',
            'species' => [
                [
                    'name' => 'Aegiceras corniculatum', 'local' => 'saging-saging, tinduk-tindukan',
                    'note' => 'Shrub with rounded leaves; its fruits are curved like small horns.',
                    'image' => 'images/genera/species/aegiceras-corniculatum-tree.jpg', 'credit' => 'Photo: Vengolis, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Aegiceras_corniculatum_07712.jpg',
                    'leaves' => ['note' => 'Curved, horn-shaped fruits hang in clusters.', 'image' => 'images/genera/species/aegiceras-corniculatum-leaves.jpg', 'credit' => 'Photo: Vengolis, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Aegiceras_corniculatum_07681.JPG'],
                ],
                [
                    'name' => 'Aegiceras floridum', 'local' => 'saging-saging, tinduk-tindukan',
                    'note' => 'Like A. corniculatum, but its fruits are straight.',
                    'image' => 'images/genera/species/aegiceras-floridum-tree.jpg',
                ],
            ],
        ],
        'Brownlowia' => [
            'local' => 'Maragomon',
            'about' => 'A scrambling shrub with long, narrow leaves, along muddy river banks, often beside nipa.',
            'color' => '#a0522d',
            'more' => true,
            'image' => 'images/genera/brownlowia.jpg',
            'credit' => 'Photo: J. H. Primavera, Field Guide to Philippine Mangroves',
            'source' => '',
            'species' => [
                [
                    'name' => 'Brownlowia tersa', 'local' => 'maragomon',
                    'note' => 'Scrambling shrub on muddy river banks, often among nipa palms.',
                    'image' => 'images/genera/species/brownlowia-tersa-tree.jpg',
                ],
            ],
        ],
        'Camptostemon' => [
            'local' => 'Gapas-gapas',
            'about' => 'A tree with thick, glossy, rounded leaves and roots that spread from the trunk base. Rare.',
            'color' => '#5d6d7e',
            'more' => true,
            'image' => 'images/genera/camptostemon.jpg',
            'credit' => 'Photo: J. H. Primavera, Field Guide to Philippine Mangroves',
            'source' => '',
            'species' => [
                [
                    'name' => 'Camptostemon philippinensis', 'local' => 'gapas-gapas',
                    'note' => 'Tree with glossy leaves and spreading roots; rare and endangered.',
                    'image' => 'images/genera/species/camptostemon-philippinensis-tree.jpg',
                ],
            ],
        ],
        'Excoecaria' => [
            'local' => 'Lipata',
            'about' => 'A tree whose milky sap burns the skin and eyes ("blind-your-eye"). Leaves turn red-orange before falling.',
            'color' => '#c9a400',
            'more' => true,
            'image' => 'images/genera/excoecaria.jpg',
            'credit' => 'Photo: Vengolis, CC BY-SA 4.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Blind-your-eye_mangrove_02007.jpg',
            'species' => [
                [
                    'name' => 'Excoecaria agallocha', 'local' => 'lipata, buta-buta',
                    'note' => 'Tree with milky, irritating sap: keep it away from the eyes.',
                    'image' => 'images/genera/species/excoecaria-agallocha-tree.jpg', 'credit' => 'Photo: Bernard DUPONT from FRANCE, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Buta_Buta_or_Blind_Your_Eye_(Excoecaria_agallocha)_(15113398793).jpg',
                    'leaves' => ['note' => 'Glossy leaves with clusters of small green fruits.', 'image' => 'images/genera/species/excoecaria-agallocha-leaves.jpg', 'credit' => 'Photo: Vengolis, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Blind-your-eye_mangrove_02055.jpg'],
                ],
            ],
        ],
        'Heritiera' => [
            'local' => 'Dungon',
            'about' => 'A large tree on the landward edge with big buttress roots, leaves silvery underneath and keeled, boat-shaped fruits.',
            'color' => '#3d5a80',
            'more' => true,
            'image' => 'images/genera/heritiera.jpg',
            'credit' => 'Photo: k14, CC BY 2.1 jp',
            'source' => 'https://commons.wikimedia.org/wiki/File:Heritiera_littoralis_-_Sakishimasuo_-_Iriomote_island_Japan2.jpg',
            'roots' => ['note' => 'Big, plank-like buttress roots spread from the trunk.', 'image' => 'images/genera/species/heritiera-littoralis-roots.jpg', 'credit' => 'Photo: Kugel~commonswiki, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Heritiera_littoralis_at_Aha,_Kunigami_202506_02.jpg'],
            'species' => [
                [
                    'name' => 'Heritiera littoralis', 'local' => 'dungon',
                    'note' => 'Large tree with buttress roots on the landward edge.',
                    'image' => 'images/genera/species/heritiera-littoralis-tree.jpg', 'credit' => 'Photo: Wiki Farazi, CC0', 'source' => 'https://commons.wikimedia.org/wiki/File:Heritiera_littoralis_at_Kepong_Botanical_Garden_20230625_111656.jpg',
                    'leaves' => ['note' => 'Leaves are silvery-white underneath.', 'image' => 'images/genera/species/heritiera-littoralis-leaves.jpg', 'credit' => 'Photo: Wiki Farazi, CC0', 'source' => 'https://commons.wikimedia.org/wiki/File:Heritiera_littoralis_at_Kepong_Botanical_Garden_20230625_111702.jpg'],
                    'roots' => ['image' => 'images/genera/species/heritiera-littoralis-roots.jpg', 'credit' => 'Photo: Kugel~commonswiki, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Heritiera_littoralis_at_Aha,_Kunigami_202506_02.jpg'],
                ],
            ],
        ],
        'Kandelia' => [
            'local' => '',
            'about' => 'A small tree with long, slender seedlings. In the Philippines it is found only in Baler and Casiguran Bay, Aurora.',
            'color' => '#2a9d8f',
            'more' => true,
            'image' => 'images/genera/kandelia.jpg',
            'credit' => 'Photo: Vengolis, CC BY-SA 4.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Kandelia_candel_00897.JPG',
            'species' => [
                [
                    'name' => 'Kandelia candel', 'local' => '',
                    'note' => 'Small tree with long, thin seedlings; in the Philippines only in Aurora.',
                    'image' => 'images/genera/species/kandelia-candel-tree.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Kandale_(Kannada-_%C2%BF_%E0%B2%95%E0%B2%BE%E0%B2%82%E0%B2%A6%E0%B2%B3%E0%B3%86_%3F)_(5508646195).jpg',
                    'leaves' => ['note' => 'Star-shaped white flowers with fringed petals.', 'image' => 'images/genera/species/kandelia-candel-leaves.jpg', 'credit' => 'Photo: Vengolis, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Kandelia_candel_04008.jpg'],
                ],
            ],
        ],
        'Lumnitzera' => [
            'local' => 'Tabao',
            'about' => 'A shrub or small tree with thick, small leaves at the twig tips and white or red flowers. On firmer, landward ground.',
            'color' => '#e4572e',
            'more' => true,
            'image' => 'images/genera/lumnitzera.jpg',
            'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Lumnitzera_racemosa_(5926845107).jpg',
            'species' => [
                [
                    'name' => 'Lumnitzera littorea', 'local' => 'tabao, culasi',
                    'note' => 'Tree with bright red flowers.',
                    'image' => 'images/genera/species/lumnitzera-littorea-tree.jpg', 'credit' => 'Photo: Foo Chuan Wei, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Lumnitzera_littorea_-_Brunei_-_508718732.jpg',
                    'leaves' => ['note' => 'Red flowers at the tips of the shoots, among thick, small leaves.', 'image' => 'images/genera/species/lumnitzera-littorea-leaves.jpg', 'credit' => 'Photo: Foo Chuan Wei, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Lumnitzera_littorea_-_Brunei_-_508718735.jpg'],
                ],
                [
                    'name' => 'Lumnitzera racemosa', 'local' => 'tabao, culasi',
                    'note' => 'Shrub with white flowers, on firmer ground.',
                    'image' => 'images/genera/species/lumnitzera-racemosa-tree.jpg', 'credit' => 'Photo: Dinesh Valke from Thane, India, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Lumnitzera_racemosa_(11544446473).jpg',
                    'leaves' => ['note' => 'Small white flowers along the shoots; thick, notched leaves.', 'image' => 'images/genera/species/lumnitzera-racemosa-leaves.jpg', 'credit' => 'Photo: Ton Rulkens from Mozambique, CC BY-SA 2.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Lumnitzera_racemosa_2_(8348955943).jpg'],
                ],
            ],
        ],
        'Osbornia' => [
            'local' => 'Tawalis',
            'about' => 'A small, many-stemmed shrub whose crushed leaves smell of eucalyptus, on sandy or rocky shores.',
            'color' => '#8d6e63',
            'more' => true,
            'image' => 'images/genera/osbornia.jpg',
            'credit' => 'Photo: Tony van Kampen, CC BY 4.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Osbornia_octodonta_150892148.jpg',
            'species' => [
                [
                    'name' => 'Osbornia octodonta', 'local' => 'tawalis, bunot-bunot',
                    'note' => 'Many-stemmed shrub; crushed leaves smell of eucalyptus.',
                    'image' => 'images/genera/species/osbornia-octodonta-tree.jpg', 'credit' => 'Photo: coenobita, CC BY 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Osbornia_octodonta_25207581.jpg',
                    'leaves' => ['note' => 'Small leaves and fluffy white flowers.', 'image' => 'images/genera/species/osbornia-octodonta-leaves.jpg', 'credit' => 'Photo: coenobita, CC BY 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Osbornia_octodonta_29711773.jpg'],
                ],
            ],
        ],
        'Pemphis' => [
            'local' => 'Bantigi',
            'about' => 'A twisted shrub or small tree with small grey-green leaves on rocky, coral shores. Its very hard wood is prized for bonsai.',
            'color' => '#b5838d',
            'more' => true,
            'image' => 'images/genera/pemphis.jpg',
            'credit' => 'Photo: M108t, CC BY 4.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Pemphis_acidula_at_Shiratorisaki,_Irabu,_Miyakojima,_Okinawa.jpg',
            'species' => [
                [
                    'name' => 'Pemphis acidula', 'local' => 'bantigi',
                    'note' => 'Twisted shrub on rocky, coral shores.',
                    'image' => 'images/genera/species/pemphis-acidula-tree.jpg', 'credit' => 'Photo: B.navez, CC BY-SA 3.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Pemphis_acidula_bushes.jpg',
                    'leaves' => ['note' => 'Small grey-green leaves and white, six-petalled flowers.', 'image' => 'images/genera/species/pemphis-acidula-leaves.jpg', 'credit' => 'Photo: Monofruit, CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Pemphis_acidula_(fleur).jpg'],
                ],
            ],
        ],
        'Scyphiphora' => [
            'local' => 'Nilad',
            'about' => 'A shrub with glossy, rounded leaves and small white-pink flowers on the landward side. Manila (Maynilad) is named after it.',
            'color' => '#577590',
            'more' => true,
            'image' => 'images/genera/scyphiphora.jpg',
            'credit' => 'Photo: Wibowo Djatmiko (Wie146), CC BY-SA 4.0',
            'source' => 'https://commons.wikimedia.org/wiki/File:Scyphip_hydrop_111021-19090_kbu.jpg',
            'species' => [
                [
                    'name' => 'Scyphiphora hydrophyllacea', 'local' => 'nilad',
                    'note' => 'Shrub with glossy, rounded leaves on the landward side.',
                    'image' => 'images/genera/species/scyphiphora-hydrophyllacea-tree.jpg', 'credit' => 'Photo: Wibowo Djatmiko (Wie146), CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Scyphip_hydrop_111021-19093_kbu.jpg',
                    'leaves' => ['note' => 'Small white flowers in clusters among glossy leaves.', 'image' => 'images/genera/species/scyphiphora-hydrophyllacea-leaves.jpg', 'credit' => 'Photo: Wibowo Djatmiko (Wie146), CC BY-SA 4.0', 'source' => 'https://commons.wikimedia.org/wiki/File:Scyphip_hydrop_111021-19089_kbu.jpg'],
                ],
            ],
        ],
    ];

    /**
     * Where the species and local names come from, and the credit for the species photos taken from that guide
     * (those without their own `credit`). Keep it shown wherever those photos are.
     */
    public const SPECIES_CREDIT = 'Species and local names: J. H. Primavera, Field Guide to Philippine Mangroves (PTFCF / ZSL-Philippines). Photo from the guide: Primavera et al. 2004, Handbook of Mangroves in the Philippines – Panay (SEAFDEC/AQD, UNESCO).';

    /** Colour for genera that are not in the list above (typed in as "Other"). */
    public const OTHER_COLOR = '#909399';

    /**
     * Every genus in the list, in order: what the genus pickers offer (Delineate, the drone review editor and
     * Planting Recommendation all read this list, so a genus added above appears everywhere).
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::INFO);
    }

    /** Listed behind "More genera" in the pickers (`more`): the main genera are always shown. */
    public static function isMore(string $genus): bool
    {
        return (bool) (self::INFO[$genus]['more'] ?? false);
    }

    /** How many genera sit behind "More genera". */
    public static function moreCount(): int
    {
        return count(array_filter(self::INFO, fn (array $info) => $info['more'] ?? false));
    }

    /**
     * Genus => local name, for the "(local name)" labels in the pages' scripts. Genera without one are left out.
     *
     * @return array<string, string>
     */
    public static function localNames(): array
    {
        return array_filter(array_map(fn (array $info) => (string) ($info['local'] ?? ''), self::INFO));
    }

    /** @return array{local: ?string, about: ?string, color: string, image?: string, credit?: string, source?: string} */
    public static function info(string $genus): array
    {
        return self::INFO[$genus] ?? ['local' => null, 'about' => null, 'color' => self::OTHER_COLOR];
    }

    /**
     * The list for pages' JavaScript, with each sample photo as a full URL.
     *
     * @return array<string, array{local: string, about: string, color: string, image: string, credit: string, source: string, species: list<array{name: string, local: string, note: string, image: string, credit?: string, source?: string, leaves?: array<string, string>, roots?: array<string, string>}>, roots?: array<string, string>}>
     */
    public static function forClient(): array
    {
        return array_map(fn (array $info) => [
            'image' => self::photoUrl($info['image']),
            'species' => array_map(fn (array $species) => [
                'image' => self::photoUrl($species['image']),
                'thumb' => self::photoUrl(self::thumbPath($species['image'])),
                'parts' => self::speciesParts($species, $info),
            ] + $species, $info['species'] ?? []),
        ] + $info, self::INFO);
    }

    /**
     * The photos the viewer offers for one species, one at a time: the tree, then its leaves and roots when there
     * is a photo. A species without its own roots photo shows the genus's (`genusTypical`), since roots are mostly
     * the same across a genus.
     *
     * @return list<array{key: string, label: string, image: string, note: ?string, credit: ?string, source: ?string, genusTypical: bool}>
     */
    private static function speciesParts(array $species, array $genus): array
    {
        $part = fn (string $key, string $label, array $photo, bool $genusTypical = false) => [
            'key' => $key,
            'label' => $label,
            'image' => self::photoUrl($photo['image']),
            'note' => $photo['note'] ?? null,
            'credit' => $photo['credit'] ?? null,
            'source' => $photo['source'] ?? null,
            'genusTypical' => $genusTypical,
        ];

        $parts = [$part('tree', 'Tree', $species)];
        if (isset($species['leaves']['image'])) {
            $parts[] = $part('leaves', 'Leaves', $species['leaves']);
        }
        if (isset($species['roots']['image'])) {
            $parts[] = $part('roots', 'Roots', ['note' => $species['roots']['note'] ?? $genus['roots']['note'] ?? null] + $species['roots']);
        } elseif (isset($genus['roots']['image'])) {
            $parts[] = $part('roots', 'Roots', ['note' => $species['roots']['note'] ?? $genus['roots']['note'] ?? null] + $genus['roots'], true);
        }

        return $parts;
    }

    /** Full URL with the file's modified time, so a replaced photo isn't served from a browser or Cloudflare cache. */
    /** The 240 px copy of a species photo (public/images/genera/species/thumbs), else the photo itself. */
    private static function thumbPath(string $path): string
    {
        $thumb = dirname($path).'/thumbs/'.basename($path);

        return is_file(public_path($thumb)) ? $thumb : $path;
    }

    private static function photoUrl(string $path): string
    {
        $modified = @filemtime(public_path($path));

        return asset($path).($modified ? '?v='.$modified : '');
    }
}
