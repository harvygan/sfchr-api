


<?php if($result->num_rows): ?>
    <?php while($row = $result->fetch_assoc()): ?>
    <?php endwhile; ?>
<?php else: ?>
<?php endif; ?>

<?= $row[''] ?>

<?php if($row['']==''): ?>
<?php else: ?>
<?php endif; ?>