<?php
// Run with TEST_MYSQL_DSN and TEST_MYSQL_USER. Fixtures only live for this connection.
use App\Core\Database;
use App\Core\View;
use App\Services\Website;

require __DIR__ . '/../../bootstrap/app.php';
restore_exception_handler();
$db = new PDO(getenv('TEST_MYSQL_DSN'), getenv('TEST_MYSQL_USER'), getenv('TEST_MYSQL_PASSWORD'));
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE',
    file_get_contents(BASE_PATH . '/database/migrations/034_website_content.sql')));
(new ReflectionProperty(Database::class, 'instance'))->setValue(null, $db);

function checkWebsite(bool $pass): void
{
    if (!$pass) throw new RuntimeException('Website check failed at line ' . debug_backtrace()[0]['line']);
}

$hero = Website::find('home', 1);
Website::save('home', $hero, ['title'=>'New headline', 'body'=>'New text'], null);
checkWebsite(Website::find('home', 1)['title'] === 'New headline');
try {
    Website::delete($hero);
    throw new RuntimeException('Homepage was deleted');
} catch (DomainException $expected) {}

$service = ['title'=>'Delivery', 'body'=>'Per package', 'published'=>'on'];
try {
    Website::save('services', null, $service + ['price'=>'-100'], null);
    throw new RuntimeException('Negative price accepted');
} catch (DomainException $expected) {}
Website::save('services', null, $service + ['price'=>'1250.50'], null);
$services = Website::entries('services');
checkWebsite(count($services) === 1 && $services[0]['price'] === '1250.50');
checkWebsite(str_contains(View::component('public/shared/content-list',
    ['kind'=>'services', 'entries'=>$services]), 'KES 1,250.50'));

$post = ['title'=>'A draft', 'body'=>'<script>Example</script>'];
Website::save('blog', null, $post, null);
$draft = Website::entries('blog', false)[0];
checkWebsite(!Website::entries('blog') && !Website::find('blog', $draft['id']));
Website::save('blog', $draft, $post + ['published'=>'on'], null);
$article = Website::find('blog', $draft['id']);
checkWebsite(count(Website::entries('blog')) === 1 && $article['published_at'] !== null);
checkWebsite(str_contains(View::render('public/article', ['post'=>$article], null), '&lt;script&gt;'));
Website::save('blog', $article, $post, null);
checkWebsite(!Website::find('blog', $draft['id']));
Website::delete($draft);
Website::delete($services[0]);
checkWebsite(!Website::entries('blog', false) && !Website::entries('services', false));
echo "Website tests passed.\n";
