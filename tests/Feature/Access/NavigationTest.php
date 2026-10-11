<?php

/**
 * Menu de chaque espace (resources/js/lib/role-navigation.ts) : un lien n'ouvre jamais l'espace d'un autre rôle,
 * qui répondrait 403. Le fichier est lu tel quel : chaque `href` renvoie à un import de `@/routes/<espace>`.
 */
it('links every menu entry to its own role space', function () {
    $source = (string) file_get_contents(resource_path('js/lib/role-navigation.ts'));

    preg_match_all("/import \\{ \\w+ as (\\w+) \\} from '@\\/routes\\/([a-z-]+)[^']*';/", $source, $imports, PREG_SET_ORDER);
    $espaces = collect($imports)->mapWithKeys(fn (array $import) => [$import[1] => $import[2]]);

    preg_match('/roleModules: Record<RoleName, RoleModule\[\]> = \{(.*?)\n\};/s', $source, $modules);
    preg_match_all('/^    (patient|praticien|administratif|dsi): \[(.*?)^    \],/ms', $modules[1] ?? '', $sections, PREG_SET_ORDER);
    expect($sections)->toHaveCount(4);

    $ecarts = [];
    foreach ($sections as [, $role, $contenu]) {
        preg_match_all('/href: (\w+)\.url\(\)/', $contenu, $liens);
        foreach ($liens[1] as $alias) {
            if ($espaces->get($alias) !== $role) {
                $ecarts[] = "{$role} → {$alias} (@/routes/".($espaces->get($alias) ?? '?').')';
            }
        }
    }

    expect($ecarts)->toBe([]);
});
