<?php
// Inladen na bootstrap.php en news_helpers.php.
function link_validate(array $post): array {
    $title=trim((string)($post['title'] ?? ''));
    $description=trim((string)($post['description'] ?? ''));
    $url=news_url(trim((string)($post['url'] ?? '')));
    $order=filter_var($post['sort_order'] ?? null, FILTER_VALIDATE_INT);
    if (mb_strlen($title)<2 || mb_strlen($title)>140 || mb_strlen($description)>500 || $order===false || $order<-100000 || $order>100000) {
        throw new RuntimeException('Controleer titel (2–140 tekens), beschrijving (max. 500) en sorteervolgorde (-100000 t/m 100000).');
    }
    return [$title,$description,$url,hash('sha256',$url),$order,isset($post['is_active'])?1:0];
}
