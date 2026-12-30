<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261229002143 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE ingredients (id BINARY(16) NOT NULL, name VARCHAR(120) NOT NULL, slug VARCHAR(140) NOT NULL, aisle VARCHAR(20) NOT NULL, is_pantry_staple TINYINT NOT NULL, compatible_diets JSON NOT NULL, dietary_flags JSON NOT NULL, icon LONGTEXT DEFAULT NULL, UNIQUE INDEX uniq_ingredients_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE meal_plan_slots (id BINARY(16) NOT NULL, date DATE NOT NULL, meal_type VARCHAR(10) NOT NULL, servings INT NOT NULL, is_leftover TINYINT NOT NULL, user_id BINARY(16) NOT NULL, recipe_id BINARY(16) NOT NULL, INDEX idx_meal_plan_user_date (user_id, date), INDEX IDX_CBEC6A6A76ED395 (user_id), INDEX IDX_CBEC6A659D8A214 (recipe_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE recipe_ingredients (id BINARY(16) NOT NULL, quantity DOUBLE PRECISION NOT NULL, unit VARCHAR(10) NOT NULL, is_scalable TINYINT NOT NULL, alternatives VARCHAR(180) DEFAULT NULL, recipe_id BINARY(16) NOT NULL, ingredient_id BINARY(16) NOT NULL, INDEX IDX_9F925F2B59D8A214 (recipe_id), INDEX IDX_9F925F2B933FE08C (ingredient_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE recipes (id BINARY(16) NOT NULL, title VARCHAR(160) NOT NULL, slug VARCHAR(180) NOT NULL, description LONGTEXT NOT NULL, status VARCHAR(20) NOT NULL, category VARCHAR(20) NOT NULL, difficulty SMALLINT NOT NULL, prep_time_minutes INT NOT NULL, cook_time_minutes INT NOT NULL, base_servings INT NOT NULL, kcal_per_serving INT NOT NULL, is_weight_loss TINYINT NOT NULL, image_url VARCHAR(255) NOT NULL, steps JSON NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_recipes_status (status), UNIQUE INDEX uniq_recipes_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_pantry (id BINARY(16) NOT NULL, updated_at DATETIME NOT NULL, user_id BINARY(16) NOT NULL, ingredient_id BINARY(16) NOT NULL, UNIQUE INDEX uniq_user_pantry (user_id, ingredient_id), INDEX IDX_C7317BF2A76ED395 (user_id), INDEX IDX_C7317BF2933FE08C (ingredient_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_recipes (id BINARY(16) NOT NULL, status VARCHAR(20) NOT NULL, rating SMALLINT DEFAULT NULL, personal_note LONGTEXT DEFAULT NULL, cooked_count INT NOT NULL, last_cooked_at DATETIME DEFAULT NULL, user_id BINARY(16) NOT NULL, recipe_id BINARY(16) NOT NULL, UNIQUE INDEX uniq_user_recipe (user_id, recipe_id), INDEX IDX_FB64FCBFA76ED395 (user_id), INDEX IDX_FB64FCBF59D8A214 (recipe_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_recipe_tags (user_recipe_id BINARY(16) NOT NULL, user_tag_id BINARY(16) NOT NULL, INDEX IDX_B9BC076C59382FF0 (user_recipe_id), INDEX IDX_B9BC076CDF80782C (user_tag_id), PRIMARY KEY (user_recipe_id, user_tag_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_requests (id BINARY(16) NOT NULL, type VARCHAR(30) NOT NULL, token_hash VARCHAR(64) DEFAULT NULL, code_hash VARCHAR(64) DEFAULT NULL, payload JSON DEFAULT NULL, failed_attempts INT NOT NULL, expires_at DATETIME NOT NULL, used_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, user_id BINARY(16) NOT NULL, INDEX idx_user_requests_token (token_hash), INDEX idx_user_requests_user_type (user_id, type), INDEX IDX_9B083251A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_tags (id BINARY(16) NOT NULL, label VARCHAR(40) NOT NULL, color_hex VARCHAR(7) NOT NULL, user_id BINARY(16) NOT NULL, INDEX IDX_153DD8EFA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE users (id BINARY(16) NOT NULL, username VARCHAR(80) NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, roles JSON NOT NULL, default_servings INT NOT NULL, nutritional_goal VARCHAR(20) NOT NULL, default_diets JSON NOT NULL, excluded_ingredient_ids JSON NOT NULL, onboarding_completed_at DATETIME DEFAULT NULL, firstname VARCHAR(80) DEFAULT NULL, lastname VARCHAR(80) DEFAULT NULL, avatar_url VARCHAR(255) DEFAULT NULL, email_verified_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, UNIQUE INDEX uniq_users_email (email), UNIQUE INDEX uniq_users_username (username), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE meal_plan_slots ADD CONSTRAINT FK_CBEC6A6A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE meal_plan_slots ADD CONSTRAINT FK_CBEC6A659D8A214 FOREIGN KEY (recipe_id) REFERENCES recipes (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE recipe_ingredients ADD CONSTRAINT FK_9F925F2B59D8A214 FOREIGN KEY (recipe_id) REFERENCES recipes (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE recipe_ingredients ADD CONSTRAINT FK_9F925F2B933FE08C FOREIGN KEY (ingredient_id) REFERENCES ingredients (id)');
        $this->addSql('ALTER TABLE user_pantry ADD CONSTRAINT FK_C7317BF2A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_pantry ADD CONSTRAINT FK_C7317BF2933FE08C FOREIGN KEY (ingredient_id) REFERENCES ingredients (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_recipes ADD CONSTRAINT FK_FB64FCBFA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_recipes ADD CONSTRAINT FK_FB64FCBF59D8A214 FOREIGN KEY (recipe_id) REFERENCES recipes (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_recipe_tags ADD CONSTRAINT FK_B9BC076C59382FF0 FOREIGN KEY (user_recipe_id) REFERENCES user_recipes (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_recipe_tags ADD CONSTRAINT FK_B9BC076CDF80782C FOREIGN KEY (user_tag_id) REFERENCES user_tags (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_requests ADD CONSTRAINT FK_9B083251A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_tags ADD CONSTRAINT FK_153DD8EFA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE meal_plan_slots DROP FOREIGN KEY FK_CBEC6A6A76ED395');
        $this->addSql('ALTER TABLE meal_plan_slots DROP FOREIGN KEY FK_CBEC6A659D8A214');
        $this->addSql('ALTER TABLE recipe_ingredients DROP FOREIGN KEY FK_9F925F2B59D8A214');
        $this->addSql('ALTER TABLE recipe_ingredients DROP FOREIGN KEY FK_9F925F2B933FE08C');
        $this->addSql('ALTER TABLE user_pantry DROP FOREIGN KEY FK_C7317BF2A76ED395');
        $this->addSql('ALTER TABLE user_pantry DROP FOREIGN KEY FK_C7317BF2933FE08C');
        $this->addSql('ALTER TABLE user_recipes DROP FOREIGN KEY FK_FB64FCBFA76ED395');
        $this->addSql('ALTER TABLE user_recipes DROP FOREIGN KEY FK_FB64FCBF59D8A214');
        $this->addSql('ALTER TABLE user_recipe_tags DROP FOREIGN KEY FK_B9BC076C59382FF0');
        $this->addSql('ALTER TABLE user_recipe_tags DROP FOREIGN KEY FK_B9BC076CDF80782C');
        $this->addSql('ALTER TABLE user_requests DROP FOREIGN KEY FK_9B083251A76ED395');
        $this->addSql('ALTER TABLE user_tags DROP FOREIGN KEY FK_153DD8EFA76ED395');
        $this->addSql('DROP TABLE ingredients');
        $this->addSql('DROP TABLE meal_plan_slots');
        $this->addSql('DROP TABLE recipe_ingredients');
        $this->addSql('DROP TABLE recipes');
        $this->addSql('DROP TABLE user_pantry');
        $this->addSql('DROP TABLE user_recipes');
        $this->addSql('DROP TABLE user_recipe_tags');
        $this->addSql('DROP TABLE user_requests');
        $this->addSql('DROP TABLE user_tags');
        $this->addSql('DROP TABLE users');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
