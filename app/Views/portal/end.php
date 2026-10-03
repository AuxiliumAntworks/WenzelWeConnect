    </main>
    <footer class="wc-customer-portal__footer">
        <div><strong><?= e($portal['footer']['label']) ?></strong>
            <?php if ($portal['footer']['text'] !== ''): ?><p><?= nl2br(e($portal['footer']['text'])) ?></p><?php endif; ?>
        </div>
        <nav aria-label="Unternehmensinformationen">
            <?php foreach (['website','imprint'] as $key): ?>
                <?php if ($portal['footer'][$key.'_url'] !== ''): ?>
                    <a href="<?= e($portal['footer'][$key.'_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($portal['footer'][$key.'_label']) ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    </footer>
</div>
</body>
</html>
