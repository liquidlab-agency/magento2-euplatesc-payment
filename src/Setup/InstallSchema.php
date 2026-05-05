<?php

namespace EuroPayment\EuPlatesc\Setup;
 
use Magento\Framework\Setup\InstallSchemaInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use Magento\Framework\Setup\ModuleContextInterface;
 
class InstallSchema implements InstallSchemaInterface
{
    public function install(SchemaSetupInterface $setup, ModuleContextInterface $context)
    {
		/* THE INVOICE_ID IS NOW SENT IN THE POST REQUEST SO IS NO NEED FOR THIS TABLE*/
		/*
        $setup->startSetup();
		 
        $table = $setup->getConnection()->newTable(
            $setup->getTable('euplatesc_ipn')
        )->addColumn(
            'id',
            \Magento\Framework\DB\Ddl\Table::TYPE_INTEGER,
            null,
            ['identity' => true, 'unsigned' => true, 'nullable' => false, 'primary' => true],
            'Id'
        )->addColumn(
            'ep_id',
            \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
            50,
            ['nullable' => false],
            'Euplatesc ID'
        )->addColumn(
            'invoice_id',
            \Magento\Framework\DB\Ddl\Table::TYPE_TEXT,
            50,
            ['nullable' => false],
            'Invoice ID'
        );
        $setup->getConnection()->createTable($table);
 
        $setup->endSetup();
		*/
	}
}

?>