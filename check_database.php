<?php
/**
 * Script de vérification de la base de données pour le système de catégories
 * 
 * Exécuter avec: php check_database.php
 */

// Configuration
define('DEBUG_MODE', true);

require_once __DIR__ . '/config/database.php';

echo "🔍 Vérification de la Base de Données\n";
echo "=====================================\n\n";

// 1. Test de connexion à PostgreSQL
echo "1. Test de connexion PostgreSQL...\n";
try {
    $db = Database::getInstance();
    echo "   ✅ Connexion PostgreSQL: OK\n";
    
    // Tester une requête simple
    $version = $db->fetchOne("SELECT version() as version");
    echo "   📊 Version PostgreSQL: " . $version['version'] . "\n";
    
} catch (Exception $e) {
    echo "   ❌ Erreur de connexion: " . $e->getMessage() . "\n";
    echo "\n💡 Vérifiez:\n";
    echo "   - PostgreSQL est démarré\n";
    echo "   - Paramètres dans config/database.php\n";
    echo "   - Base de données 'caisse_regie' existe\n";
    exit(1);
}

echo "\n";

// 2. Vérification de la table categories_pieces_achat
echo "2. Vérification de la table 'categories_pieces_achat'...\n";
try {
    $tables = $db->fetchAll("
        SELECT table_name 
        FROM information_schema.tables 
        WHERE table_schema = 'public' 
        AND table_name = 'categories_pieces_achat'
    ");
    
    if (empty($tables)) {
        echo "   ❌ Table 'categories_pieces_achat' n'existe pas\n";
        echo "\n💡 Créer la table avec:\n";
        echo "   - Migration: database/run_categories_migration.sh\n";
        echo "   - Script SQL: database/create_categories_pieces_achat.sql\n";
        
        // Proposer de créer la table automatiquement
        echo "\n❓ Voulez-vous créer la table maintenant? (y/n): ";
        $handle = fopen("php://stdin", "r");
        $line = fgets($handle);
        if(trim($line) === 'y') {
            createCategoriesTable($db);
        }
        echo "\n";
    } else {
        echo "   ✅ Table 'categories_pieces_achat': OK\n";
        
        // Vérifier la structure de la table
        $columns = $db->fetchAll("
            SELECT column_name, data_type, is_nullable, column_default
            FROM information_schema.columns 
            WHERE table_name = 'categories_pieces_achat'
            ORDER BY ordinal_position
        ");
        
        echo "   📋 Structure de la table:\n";
        $expectedColumns = [
            'id' => 'serial primary key',
            'code' => 'varchar',
            'nom' => 'varchar', 
            'description' => 'text',
            'icone' => 'varchar',
            'couleur' => 'varchar',
            'actif' => 'boolean',
            'ordre_affichage' => 'integer',
            'created_at' => 'timestamp',
            'updated_at' => 'timestamp'
        ];
        
        $foundColumns = [];
        foreach ($columns as $col) {
            $foundColumns[$col['column_name']] = true;
            $nullable = $col['is_nullable'] === 'YES' ? 'NULL' : 'NOT NULL';
            $default = $col['column_default'] ? " DEFAULT {$col['column_default']}" : '';
            echo "      - {$col['column_name']}: {$col['data_type']} {$nullable}{$default}\n";
        }
        
        // Vérifier les colonnes manquantes
        foreach ($expectedColumns as $col => $type) {
            if (!isset($foundColumns[$col])) {
                echo "      ⚠️  Colonne manquante: {$col}\n";
            }
        }
    }
    
} catch (Exception $e) {
    echo "   ❌ Erreur lors de la vérification: " . $e->getMessage() . "\n";
}

echo "\n";

// 3. Test des données existantes
echo "3. Test des données existantes...\n";
try {
    $categories = $db->fetchAll("SELECT COUNT(*) as count FROM categories_pieces_achat");
    $count = $categories[0]['count'];
    echo "   📊 Nombre de catégories: {$count}\n";
    
    if ($count > 0) {
        // Afficher quelques catégories exemples
        $examples = $db->fetchAll("
            SELECT id, code, nom, icone, couleur, actif 
            FROM categories_pieces_achat 
            LIMIT 5
        ");
        
        echo "   📋 Exemples de catégories:\n";
        foreach ($examples as $cat) {
            $status = $cat['actif'] ? '✅' : '❌';
            echo "      {$status} [{$cat['code']}] {$cat['nom']} ({$cat['icone']})\n";
        }
    }
    
} catch (Exception $e) {
    echo "   ❌ Erreur lors de la lecture: " . $e->getMessage() . "\n";
}

echo "\n";

// 4. Test de l'API
echo "4. Test de l'API categories.php...\n";
$apiFile = __DIR__ . '/api/categories.php';
if (file_exists($apiFile)) {
    echo "   ✅ Fichier API trouvé: {$apiFile}\n";
    
    // Test basique de syntaxe PHP
    $syntaxCheck = shell_exec("php -l {$apiFile} 2>&1");
    if (strpos($syntaxCheck, 'No syntax errors') !== false) {
        echo "   ✅ Syntaxe PHP: OK\n";
    } else {
        echo "   ❌ Erreur de syntaxe: {$syntaxCheck}\n";
    }
} else {
    echo "   ❌ Fichier API non trouvé: {$apiFile}\n";
}

echo "\n";

// 5. Test des permissions fichiers
echo "5. Vérification des permissions...\n";
$files = [
    'config/database.php' => 'Configuration',
    'includes/helpers.php' => 'Fonctions d\'aide',
    'classes/Database.php' => 'Classe Database',
    'api/categories.php' => 'API Catégories',
    'js/main.js' => 'JavaScript principal',
    'index.php' => 'Interface principale'
];

foreach ($files as $file => $description) {
    $path = __DIR__ . '/' . $file;
    if (file_exists($path)) {
        $readable = is_readable($path) ? 'OK' : '❌';
        echo "   📁 {$description}: {$readable}\n";
    } else {
        echo "   ❌ {$description}: Non trouvé\n";
    }
}

echo "\n";

// Résumé final
echo "🔍 Résumé de la Vérification\n";
echo "=============================\n";
echo "Si tous les tests sont ✅, votre système est prêt !\n";
echo "Si certains tests sont ❌, consultez le guide de résolution.\n";
echo "\n📖 Documentation: GUIDE_RESOLUTION_PROBLEMES.md\n";
echo "🧪 Test complet: test-api-categories.html\n";

/**
 * Créer la table categories_pieces_achat si elle n'existe pas
 */
function createCategoriesTable($db) {
    echo "\n🚀 Création de la table categories_pieces_achat...\n";
    
    try {
        $sql = "
            CREATE TABLE categories_pieces_achat (
                id SERIAL PRIMARY KEY,
                code VARCHAR(50) NOT NULL UNIQUE,
                nom VARCHAR(255) NOT NULL,
                description TEXT,
                icone VARCHAR(100) DEFAULT 'fas fa-tag',
                couleur VARCHAR(7) DEFAULT '#3B82F6',
                actif BOOLEAN DEFAULT true,
                ordre_affichage INTEGER DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
            
            COMMENT ON TABLE categories_pieces_achat IS 'Table des catégories pour les pièces d''achat';
            COMMENT ON COLUMN categories_pieces_achat.code IS 'Code unique de la catégorie';
            COMMENT ON COLUMN categories_pieces_achat.nom IS 'Nom de la catégorie';
            COMMENT ON COLUMN categories_pieces_achat.icone IS 'Classe Font Awesome pour l''icône';
            COMMENT ON COLUMN categories_pieces_achat.couleur IS 'Couleur hexadécimale (#RRGGBB)';
            COMMENT ON COLUMN categories_pieces_achat.actif IS 'Statut actif/inactif de la catégorie';
            COMMENT ON COLUMN categories_pieces_achat.ordre_affichage IS 'Ordre d''affichage des catégories';
        ";
        
        $db->execute($sql);
        echo "   ✅ Table créée avec succès !\n";
        
        // Insérer quelques catégories d'exemple
        $examples = [
            ['FOURNITURE', '📦 Fournitures de Bureau', 'Articles de bureau et fournitures administratives', 'fas fa-briefcase', '#3B82F6', 1],
            ['MATERIEL', '💻 Matériel Informatique', 'Équipements et matériel informatique', 'fas fa-desktop', '#10B981', 2],
            ['TRANSPORT', '🚚 Transport et Logistique', 'Frais de transport et logistique', 'fas fa-truck', '#F59E0B', 3],
            ['COMMUNICATION', '📞 Communication', 'Frais de communication et téléphone', 'fas fa-phone', '#EF4444', 4],
            ['ENERGIE', '⚡ Énergie', 'Factures d\'électricité, gaz, fuel', 'fas fa-bolt', '#8B5CF6', 5]
        ];
        
        foreach ($examples as $example) {
            $db->execute("
                INSERT INTO categories_pieces_achat (code, nom, description, icone, couleur, ordre_affichage)
                VALUES (?, ?, ?, ?, ?, ?)
            ", $example);
        }
        
        echo "   📊 Catégories d'exemple ajoutées: " . count($examples) . "\n";
        
    } catch (Exception $e) {
        echo "   ❌ Erreur lors de la création: " . $e->getMessage() . "\n";
    }
}