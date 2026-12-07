<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Product;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Caneca Minimalista', 'description' => 'Caneca de cerâmica, 350 ml.', 'price_cents' => 3990, 'image_path' => 'img/produtos/caneca.jpg'],
            ['name' => 'Caderno Pontilhado', 'description' => 'Capa dura, 160 páginas.', 'price_cents' => 4590, 'image_path' => 'img/produtos/caderno.jpg'],
            ['name' => 'Ecobag Algodão', 'description' => 'Sacola reutilizável em algodão.', 'price_cents' => 2990, 'image_path' => 'img/produtos/ecobag.jpg'],
            ['name' => 'Garrafa Térmica', 'description' => 'Aço inox, mantém a temperatura por 12 h. 500 ml.', 'price_cents' => 8990, 'image_path' => 'img/produtos/garrafa.jpg'],
            ['name' => 'Camiseta Básica', 'description' => 'Algodão orgânico, corte reto.', 'price_cents' => 5990, 'image_path' => 'img/produtos/camiseta.jpg'],
            ['name' => 'Kit de Adesivos', 'description' => 'Seis adesivos de vinil resistentes à água.', 'price_cents' => 1490, 'image_path' => 'img/produtos/adesivos.jpg'],
        ] as $product) {
            Product::updateOrCreate(['name' => $product['name']], $product + ['active' => true]);
        }

        foreach ([
            ['name' => 'Patas Amigas', 'cause' => 'Proteção animal', 'description' => 'Resgate, castração e adoção responsável de cães e gatos.', 'image_path' => 'img/ongs/patas.jpg', 'asaas_wallet_id' => 'SIMULADA-PATAS', 'goal_cents' => 500000],
            ['name' => 'Ler é Voar', 'cause' => 'Educação', 'description' => 'Bibliotecas comunitárias e reforço escolar em periferias.', 'image_path' => 'img/ongs/livros.jpg', 'asaas_wallet_id' => 'SIMULADA-LIVROS', 'goal_cents' => 300000],
            ['name' => 'Raiz Verde', 'cause' => 'Meio ambiente', 'description' => 'Reflorestamento de nascentes com mudas nativas.', 'image_path' => 'img/ongs/raiz.jpg', 'asaas_wallet_id' => 'SIMULADA-RAIZ', 'goal_cents' => 800000],
        ] as $organization) {
            Organization::updateOrCreate(['name' => $organization['name']], $organization + ['active' => true]);
        }
    }
}
