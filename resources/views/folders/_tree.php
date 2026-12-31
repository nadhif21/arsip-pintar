<?php
$nodes = $nodes ?? [];
$currentId = (int) ($currentId ?? 0);
$depth = (int) ($depth ?? 0);
$linkMode = (string) ($linkMode ?? 'explorer');
$containsCurrent = static function (array $node) use (&$containsCurrent, $currentId): bool {
    if ((int) $node['id'] === $currentId) {
        return true;
    }
    foreach ($node['children'] ?? [] as $child) {
        if ($containsCurrent($child)) {
            return true;
        }
    }

    return false;
};
?>
<?php foreach ($nodes as $node): ?>
    <?php
    $id = (int) $node['id'];
    $children = $node['children'] ?? [];
    $href = $linkMode === 'documents'
        ? url('/documents?folder_id=' . $id)
        : url('/folders/' . $id);
    $isCurrent = $currentId === $id;
    $open = $children !== [] && ($isCurrent || $containsCurrent($node));
    ?>
    <div class="explorer-tree-node" style="--depth: <?= $depth ?>">
        <div class="explorer-tree-row<?= $isCurrent ? ' is-active' : '' ?>">
            <?php if ($children !== []): ?>
                <button class="explorer-tree-toggle" type="button" data-tree-toggle aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-label="Buka atau tutup <?= e($node['name']) ?>">
                    <?= icon($open ? 'chevron-down' : 'chevron-right') ?>
                </button>
            <?php else: ?>
                <span class="explorer-tree-spacer"></span>
            <?php endif; ?>
            <a href="<?= e($href) ?>">
                <?= icon($isCurrent ? 'folder-open' : 'folder') ?>
                <span><?= e($node['name']) ?></span>
            </a>
        </div>
        <?php if ($children !== []): ?>
            <div class="explorer-tree-children"<?= $open ? '' : ' hidden' ?>>
                <?php
                \App\Core\View::include('folders/_tree', [
                    'nodes' => $children,
                    'currentId' => $currentId,
                    'depth' => $depth + 1,
                    'linkMode' => $linkMode,
                ]);
                ?>
            </div>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
